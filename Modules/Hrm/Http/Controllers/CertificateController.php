<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Files\FileStorage;
use App\Core\Files\Models\StoredFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmCertificate;
use Modules\Hrm\Models\HrmTraining;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Modül 9: sertifika kayıtları, geçerlilik ve yenileme (özellik: sertifika). Rota: /ik/egitim/sertifikalar
 *
 *  - Kayıt: egitim.create, yalnızca kapsamındaki personel için. Görüntüleme kapsama göre; personel kendi sertifikalarını görür.
 *  - Yenileme: yeni kayıt açılırken eskisi "yenilendi" olarak işaretlenir (silinmez). Silme yalnızca yönetimde (egitim.delete).
 *  - Hatırlatma: hrm:sertifika-hatirlat komutu, ayardaki gün sayısı kala bir kez gönderir.
 */
class CertificateController
{
    use AuthorizesHrm;

    public function __construct(private HrmAccess $access, private EmployeeAccess $scope, private HrmSettings $settings, private AuditLogger $audit, private FileStorage $files) {}

    public function index(Request $request): View
    {
        $this->gate();
        $this->allow($request, 'egitim.view');
        $days = $this->days();

        $state = (string) $request->query('durum', 'active');
        $query = HrmCertificate::with(['employee.department', 'training'])->whereIn('employee_id', $this->scope->query()->select('id'));

        $query->when($state === 'expiring', fn ($q) => $q->whereNull('superseded_at')->whereNotNull('valid_until')->whereBetween('valid_until', [today()->toDateString(), today()->addDays($days)->toDateString()]))
            ->when($state === 'expired', fn ($q) => $q->whereNull('superseded_at')->whereNotNull('valid_until')->where('valid_until', '<', today()->toDateString()))
            ->when($state === 'active', fn ($q) => $q->whereNull('superseded_at'));

        $canCreate = $this->access->can('egitim.create');

        return view('hrm::egitim.certificates', [
            'certificates' => $query->orderByRaw('valid_until is null, valid_until asc')->orderByDesc('id')->paginate(30)->withQueryString(),
            'state' => in_array($state, ['active', 'expiring', 'expired', 'all'], true) ? $state : 'active', 'days' => $days,
            'canCreate' => $canCreate, 'canDelete' => $this->access->can('egitim.delete'), 'canSetting' => $this->access->can('ayarlar.manage'),
            'employees' => $canCreate ? $this->scope->query()->where('status', 'active')->orderBy('first_name')->orderBy('last_name')->limit(1500)->get() : collect(),
            'trainings' => $canCreate ? HrmTraining::where('status', '!=', 'cancelled')->orderByDesc('start_date')->limit(300)->get(['id', 'title', 'start_date']) : collect(),
            'renew' => $canCreate && ($rid = (int) $request->query('yenile', 0)) ? HrmCertificate::whereNull('superseded_at')->whereIn('employee_id', $this->scope->query()->select('id'))->find($rid) : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->gate();
        $this->allow($request, 'egitim.create');

        $data = $request->validate([
            'employee_id' => ['required', 'integer'], 'training_id' => ['nullable', 'integer'], 'title' => ['required', 'string', 'max:160'], 'issuer' => ['nullable', 'string', 'max:160'],
            'issued_on' => ['nullable', 'date'], 'valid_until' => ['nullable', 'date', 'after_or_equal:issued_on'], 'notes' => ['nullable', 'string', 'max:500'],
            'renews_id' => ['nullable', 'integer'], 'file' => ['nullable', 'file', 'max:20480'],
        ], ['employee_id.required' => 'Personel seçin.', 'title.required' => 'Sertifika adı gerekli.', 'valid_until.after_or_equal' => 'Geçerlilik sonu, veriliş tarihinden önce olamaz.', 'file.max' => 'Dosya en fazla 20 MB olabilir.']);

        $employee = $this->scope->query()->find((int) $data['employee_id']);
        if (! $employee) {
            throw ValidationException::withMessages(['employee_id' => 'Bu personel için kayıt giremezsiniz.']);
        }
        $trainingId = ($data['training_id'] ?? '') === '' ? null : (int) $data['training_id'];
        if ($trainingId !== null && ! HrmTraining::whereKey($trainingId)->exists()) {
            throw ValidationException::withMessages(['training_id' => 'Geçerli bir eğitim seçin.']);
        }

        $old = null;
        if (! empty($data['renews_id'])) {
            $old = HrmCertificate::whereNull('superseded_at')->where('employee_id', $employee->id)->find((int) $data['renews_id']);
            if (! $old) {
                throw ValidationException::withMessages(['renews_id' => 'Yenilenecek sertifika bulunamadı.']);
            }
        }

        $cert = HrmCertificate::create([
            'employee_id' => $employee->id, 'training_id' => $trainingId, 'title' => trim($data['title']), 'issuer' => trim((string) ($data['issuer'] ?? '')) ?: null,
            'issued_on' => ($data['issued_on'] ?? '') === '' ? null : $data['issued_on'], 'valid_until' => ($data['valid_until'] ?? '') === '' ? null : $data['valid_until'],
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null, 'created_by_user_id' => $request->user('web')->id,
        ]);
        if ($upload = $request->file('file')) {
            $cert->update(['file_id' => $this->files->store($upload, $employee)->id]);
        }
        $old?->update(['superseded_at' => now()]);

        $this->audit->tenant('hrm.employee_changed', "{$employee->fullName()} için “{$cert->title}” sertifikası ".($old ? 'yenilendi.' : 'eklendi.'), $cert, ['tur' => 'sertifika']);

        return redirect()->route('hrm.egitim.certificates')->with('status', $old ? 'Sertifika yenilendi.' : 'Sertifika eklendi.');
    }

    public function download(Request $request, int $id): StreamedResponse
    {
        $this->gate();
        $this->allow($request, 'egitim.view');
        $cert = HrmCertificate::whereIn('employee_id', $this->scope->query()->select('id'))->whereNotNull('file_id')->findOrFail($id);

        return $this->files->download(StoredFile::findOrFail($cert->file_id));
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->gate();
        $this->allow($request, 'egitim.delete');
        $cert = HrmCertificate::whereIn('employee_id', $this->scope->query()->select('id'))->findOrFail($id);

        if ($cert->file_id && ($file = StoredFile::find($cert->file_id))) {
            $this->files->delete($file);
        }
        $title = $cert->title;
        $cert->delete();
        $this->audit->tenant('hrm.employee_changed', "“{$title}” sertifika kaydı silindi.", null, ['tur' => 'sertifika']);

        return back()->with('status', 'Sertifika silindi.');
    }

    public function setReminderDays(Request $request): RedirectResponse
    {
        $this->gate();
        $this->allow($request, 'ayarlar.manage');
        $days = $request->validate(['days' => ['required', 'integer', 'between:1,365']], ['days.required' => 'Gün sayısı gerekli.', 'days.between' => 'Gün sayısı 1 ile 365 arasında olmalı.'])['days'];

        $this->settings->row()->update(['certificate_reminder_days' => $days]);
        $this->audit->tenant('hrm.employee_changed', 'Sertifika hatırlatma günü ayarı değiştirildi.', null, ['tur' => 'egitim_ayar', 'deger' => $days]);

        return back()->with('status', 'Hatırlatma günü güncellendi.');
    }

    private function days(): int
    {
        return (int) ($this->settings->row()->certificate_reminder_days ?? 30);
    }

    private function gate(): void
    {
        abort_unless($this->settings->featureEnabled('egitim', 'sertifika'), 404);
    }
}
