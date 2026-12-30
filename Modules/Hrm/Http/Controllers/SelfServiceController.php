<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Files\FileStorage;
use App\Core\Files\Models\StoredFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmAnnouncement;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmDocument;
use Modules\Hrm\Models\HrmDocumentAccess;
use Modules\Hrm\Models\HrmDocumentCategory;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmLeaveRequest;
use Modules\Hrm\Models\HrmLeaveType;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;
use Modules\Hrm\Support\LeaveCalculator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Modül 11: çalışan ve yönetici self servisi. Rota: /ik/self_servis
 *
 * Çalışan (ESS) yalnızca KENDİ personel kaydını görür: profil, izin bakiyesi/geçmişi, belgeleri, duyurular.
 * Kendi iletişim bilgilerini (telefon, adres, acil durum kişisi) ve fotoğrafını, işletme izin veriyorsa günceller.
 * Yönetici (MSS) kendi yönettiği departman(lar)ın ve doğrudan bağlı personelinin ekip ekranını görür.
 * Hiçbir ekran, kapsamı dışındaki bir kaydı göstermez: kendi kaydı dışında kimlik/ücret bilgisi bu modülde yoktur.
 */
class SelfServiceController
{
    use AuthorizesHrm;

    public function __construct(
        private HrmAccess $access,
        private EmployeeAccess $scope,
        private HrmSettings $settings,
        private AuditLogger $audit,
        private FileStorage $files,
    ) {}

    public function index(Request $request): View
    {
        $e = $this->scope->own();
        if (! $e) {
            return view('hrm::self.none');
        }

        $e->loadMissing(['department', 'position', 'jobTitle', 'branch', 'manager']);

        $leave = null;
        if ($this->settings->moduleEnabled('izin') && $this->access->can('izin.view')) {
            $types = HrmLeaveType::where('is_active', true)->orderBy('name')->get();
            $summary = LeaveCalculator::summary(collect([$e]), $types, now()->year)[$e->id] ?? [];
            $leave = [
                'types' => $types, 'summary' => $summary,
                'recent' => HrmLeaveRequest::with('type')->where('employee_id', $e->id)->orderByDesc('start_date')->orderByDesc('id')->limit(8)->get(),
                'canRequest' => $this->access->can('izin.create'),
            ];
        }

        $documents = collect();
        if ($this->settings->moduleEnabled('belge')) {
            $documents = $this->ownDocuments($e)->with('category')->orderByDesc('id')->limit(15)->get();
        }

        $announcements = collect();
        if ($this->settings->moduleEnabled('bildirim') && $this->settings->featureEnabled('bildirim', 'duyuru') && $this->access->can('bildirim.view')) {
            $announcements = HrmAnnouncement::where('publish_at', '<=', now())
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->where(fn ($q) => $q->whereNull('department_id')->orWhere('department_id', $e->department_id))
                ->orderByDesc('publish_at')->limit(3)->get();
        }

        return view('hrm::self.index', [
            'e' => $e, 'leave' => $leave, 'documents' => $documents, 'announcements' => $announcements,
            'canEdit' => $this->canEditInfo(), 'isManager' => $this->isManager($e),
            'photoOn' => $this->settings->featureEnabled('personel', 'fotograf') && $e->photo_file_id,
        ]);
    }

    public function photo(): Response
    {
        $e = $this->scope->own();
        abort_unless($e && $e->photo_file_id && $this->settings->featureEnabled('personel', 'fotograf'), 404);

        $file = StoredFile::findOrFail($e->photo_file_id);
        abort_unless(in_array($file->mime, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        return Storage::disk($file->disk)->response($file->path, null, [
            'Content-Type' => $file->mime, 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'", 'Cache-Control' => 'private, no-cache, must-revalidate', 'Vary' => 'Cookie',
        ]);
    }

    public function edit(Request $request): View
    {
        abort_unless($this->canEditInfo(), 404);
        $e = $this->scope->own();
        abort_unless($e, 404);

        return view('hrm::self.edit', ['e' => $e, 'photoOn' => $this->settings->featureEnabled('personel', 'fotograf')]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($this->canEditInfo(), 404);
        $this->allow($request, 'self_servis.update');
        $e = $this->scope->own();
        abort_unless($e, 404);

        $data = $request->validate([
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:500'],
            'emergency_name' => ['nullable', 'string', 'max:120'],
            'emergency_phone' => ['nullable', 'string', 'max:30'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_photo' => ['nullable', 'boolean'],
        ]);

        // Yalnızca bu dört alan kendi kaydında değişir; iş bilgileri, kimlik ve ücret alanlarına dokunulmaz.
        $changed = [];
        foreach (['phone', 'address', 'emergency_name', 'emergency_phone'] as $field) {
            $new = ($data[$field] ?? '') === '' ? null : trim($data[$field]);
            if ($new !== $e->{$field}) {
                $changed[] = $field;
                $e->{$field} = $new;
            }
        }
        $e->save();

        if ($this->settings->featureEnabled('personel', 'fotograf')) {
            $remove = $request->boolean('remove_photo');
            $upload = $request->file('photo');
            if (($remove || $upload) && $e->photo_file_id) {
                if ($old = StoredFile::find($e->photo_file_id)) {
                    $this->files->delete($old);
                }
                $e->update(['photo_file_id' => null]);
                $changed[] = 'photo';
            }
            if ($upload) {
                $e->update(['photo_file_id' => $this->files->store($upload, $e)->id]);
                $changed[] = 'photo';
            }
        }

        // İletişim verisi işlem kaydına yazılmaz; yalnızca hangi alanların değiştiği.
        if ($changed) {
            $this->audit->tenant('hrm.employee_changed', "{$e->fullName()} kendi bilgilerini güncelledi.", $e, ['kaynak' => 'self servis', 'alanlar' => array_values(array_unique($changed))]);
        }

        return redirect()->route('hrm.self_servis.index')->with('status', 'Bilgileriniz güncellendi.');
    }

    public function download(Request $request, int $id): StreamedResponse
    {
        $e = $this->scope->own();
        abort_unless($e && $this->settings->moduleEnabled('belge'), 404);

        $doc = $this->ownDocuments($e)->findOrFail($id);
        $file = $doc->file_id ? StoredFile::find($doc->file_id) : null;
        abort_unless($file, 404);

        if ($this->settings->featureEnabled('belge', 'erisim_gecmisi')) {
            HrmDocumentAccess::create(['document_id' => $doc->id, 'employee_id' => $e->id, 'document_title' => $doc->title, 'employee_name' => $e->fullName(), 'action' => 'download', 'user_id' => $request->user('web')->id]);
        }

        return $this->files->download($file);
    }

    /** Yönetici self servisi: yönettiği departmanlar (alt departmanlar dahil) ve doğrudan bağlı personel. */
    public function team(Request $request): View
    {
        abort_unless($this->settings->featureEnabled('self_servis', 'yonetici'), 404);
        $e = $this->scope->own();
        abort_unless($e && $this->isManager($e), 403);

        $deptIds = [];
        foreach (HrmDepartment::where('manager_id', $e->id)->get() as $d) {
            $deptIds = array_merge($deptIds, [$d->id], $d->descendantIds());
        }

        $team = HrmEmployee::with(['department', 'position'])
            ->where('status', HrmEmployee::STATUS_ACTIVE)->whereNull('archived_at')->whereKeyNot($e->id)
            ->where(fn ($q) => $q->where('manager_id', $e->id)->orWhereIn('department_id', $deptIds ?: [0]))
            ->orderBy('first_name')->orderBy('last_name')->get();

        $pending = $this->settings->moduleEnabled('izin') && $this->access->can('izin.approve')
            ? HrmLeaveRequest::where('status', HrmLeaveRequest::PENDING)->whereIn('employee_id', $team->pluck('id'))->count() : 0;

        $onLeave = $this->settings->moduleEnabled('izin')
            ? HrmLeaveRequest::where('status', HrmLeaveRequest::APPROVED)->whereIn('employee_id', $team->pluck('id'))
                ->whereDate('start_date', '<=', today()->toDateString())->whereDate('end_date', '>=', today()->toDateString())->pluck('employee_id')->all()
            : [];

        return view('hrm::self.team', [
            'team' => $team, 'pending' => $pending, 'onLeave' => $onLeave,
            'izin' => $this->settings->moduleEnabled('izin') && $this->access->can('izin.view'),
            'calendar' => $this->settings->moduleEnabled('izin') && $this->settings->featureEnabled('izin', 'takvim') && $this->access->can('izin.view'),
        ]);
    }

    // ── Yardımcılar ──

    private function canEditInfo(): bool
    {
        return $this->settings->featureEnabled('self_servis', 'bilgi_guncelleme') && $this->access->can('self_servis.update');
    }

    private function isManager(HrmEmployee $e): bool
    {
        return $this->settings->featureEnabled('self_servis', 'yonetici')
            && (HrmDepartment::where('manager_id', $e->id)->exists() || HrmEmployee::where('manager_id', $e->id)->exists());
    }

    /** Kendi belgeleri: güncel sürümler; hassas kategoriler yalnızca hassas belge yetkisi varsa. */
    private function ownDocuments(HrmEmployee $e)
    {
        $query = HrmDocument::query()->where('employee_id', $e->id)->where('is_current', true);

        if (! $this->access->can('alan.hassas_belge')) {
            $query->whereNotIn('category_id', HrmDocumentCategory::where('is_sensitive', true)->select('id'));
        }

        return $query;
    }
}
