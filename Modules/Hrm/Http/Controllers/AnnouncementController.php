<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Files\FileStorage;
use App\Core\Files\Models\StoredFile;
use App\Core\Tenancy\CurrentOrganization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmAnnouncement;
use Modules\Hrm\Models\HrmAnnouncementRead;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Notifications\Announced;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;
use Symfony\Component\HttpFoundation\Response;

/**
 * Modül 13: duyurular. Rota: /ik/bildirim
 *  - Okuma: bildirim.view olan herkes; yalnızca yayında olan ve kendine hedeflenen (bütün personel ya da kendi departmanı) duyurular.
 *  - Yönetim (oluştur/düzenle/sil, kimlerin okuduğu): bildirim.create / update / delete.
 *  - Duyuru görseli yalnızca duyuruyu görebilene verilir.
 */
class AnnouncementController
{
    use AuthorizesHrm;

    public function __construct(
        private CurrentOrganization $current,
        private HrmAccess $access,
        private EmployeeAccess $scope,
        private HrmSettings $settings,
        private AuditLogger $audit,
        private FileStorage $files,
    ) {}

    public function index(Request $request): View
    {
        $this->feature();

        $user = $request->user('web');
        $list = $this->visible()->orderByDesc('publish_at')->orderByDesc('id')->paginate(15);
        $read = HrmAnnouncementRead::where('user_id', $user->id)->whereIn('announcement_id', collect($list->items())->pluck('id'))->pluck('announcement_id')->all();

        return view('hrm::bildirim.index', ['list' => $list, 'read' => $read, 'canManage' => $this->access->can('bildirim.create')]);
    }

    public function show(Request $request, int $id): View
    {
        $this->feature();
        $a = $this->visible()->with('department')->findOrFail($id);

        HrmAnnouncementRead::firstOrCreate(['announcement_id' => $a->id, 'user_id' => $request->user('web')->id], ['read_at' => now()]);

        return view('hrm::bildirim.show', ['a' => $a, 'canManage' => $this->access->can('bildirim.update')]);
    }

    public function image(int $id): Response
    {
        $this->feature();
        $a = $this->visible()->findOrFail($id);
        abort_unless($a->image_file_id, 404);

        $file = StoredFile::findOrFail($a->image_file_id);
        abort_unless(in_array($file->mime, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        return Storage::disk($file->disk)->response($file->path, null, [
            'Content-Type' => $file->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    // ── Yönetim ──

    public function manage(Request $request): View
    {
        $this->feature();
        $this->allow($request, 'bildirim.create');

        $list = HrmAnnouncement::with('department')->orderByDesc('publish_at')->orderByDesc('id')->paginate(20);
        $reads = HrmAnnouncementRead::whereIn('announcement_id', collect($list->items())->pluck('id'))->selectRaw('announcement_id, count(*) as c')->groupBy('announcement_id')->pluck('c', 'announcement_id');

        return view('hrm::bildirim.manage', ['list' => $list, 'reads' => $reads, 'canUpdate' => $this->access->can('bildirim.update'), 'canDelete' => $this->access->can('bildirim.delete')]);
    }

    public function create(Request $request): View
    {
        $this->feature();
        $this->allow($request, 'bildirim.create');

        return view('hrm::bildirim.form', ['a' => null, 'departments' => HrmDepartment::orderBy('name')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->feature();
        $this->allow($request, 'bildirim.create');
        $data = $this->validated($request);

        $imageId = $request->hasFile('image') ? $this->files->store($request->file('image'))->id : null;

        $a = HrmAnnouncement::create($data + ['image_file_id' => $imageId, 'created_by_user_id' => $request->user('web')->id]);
        $this->audit->tenant('hrm.announcement_changed', "“{$a->title}” duyurusu oluşturuldu.", $a, ['islem' => 'oluşturuldu']);

        $sent = $a->state() === 'live' ? $this->notify($a, $request->user('web')) : 0;

        return redirect()->route('hrm.bildirim.manage')->with('status', $sent > 0 ? "Duyuru yayınlandı, {$sent} kişiye bildirim gitti." : 'Duyuru kaydedildi.');
    }

    public function edit(Request $request, int $id): View
    {
        $this->feature();
        $this->allow($request, 'bildirim.update');

        return view('hrm::bildirim.form', ['a' => HrmAnnouncement::findOrFail($id), 'departments' => HrmDepartment::orderBy('name')->get()]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->feature();
        $this->allow($request, 'bildirim.update');
        $a = HrmAnnouncement::findOrFail($id);
        $data = $this->validated($request);

        if ($request->hasFile('image')) {
            $old = $a->image_file_id;
            $data['image_file_id'] = $this->files->store($request->file('image'))->id;
            if ($old && ($f = StoredFile::find($old))) {
                $this->files->delete($f);
            }
        } elseif ($request->boolean('remove_image') && $a->image_file_id) {
            if ($f = StoredFile::find($a->image_file_id)) {
                $this->files->delete($f);
            }
            $data['image_file_id'] = null;
        }

        $a->update($data);
        $this->audit->tenant('hrm.announcement_changed', "“{$a->title}” duyurusu güncellendi.", $a, ['islem' => 'güncellendi']);

        return redirect()->route('hrm.bildirim.manage')->with('status', 'Duyuru güncellendi.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->feature();
        $this->allow($request, 'bildirim.delete');
        $a = HrmAnnouncement::findOrFail($id);

        if ($a->image_file_id && ($f = StoredFile::find($a->image_file_id))) {
            $this->files->delete($f);
        }
        $this->audit->tenant('hrm.announcement_changed', "“{$a->title}” duyurusu silindi.", null, ['islem' => 'silindi']);
        $a->delete();

        return redirect()->route('hrm.bildirim.manage')->with('status', 'Duyuru silindi.');
    }

    // ── Yardımcılar ──

    private function feature(): void
    {
        abort_unless($this->settings->featureEnabled('bildirim', 'duyuru'), 404);
    }

    /** Giriş yapan kullanıcıya yayında olan ve hedeflenmiş duyurular. */
    private function visible(): Builder
    {
        $department = $this->scope->own()?->department_id;

        return HrmAnnouncement::query()
            ->where('publish_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->where(function ($q) use ($department) {
                $q->whereNull('department_id');
                if ($department !== null) {
                    $q->orWhere('department_id', $department);
                }
            });
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:10000'],
            'department_id' => ['nullable', 'integer'],
            'publish_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:publish_at'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], ['title.required' => 'Başlık gerekli.', 'body.required' => 'İçerik gerekli.', 'expires_at.after' => 'Son görüntülenme tarihi yayın tarihinden sonra olmalı.', 'image.mimes' => 'Görsel jpg, png ya da webp olmalı.']);

        $department = null;
        if (! empty($data['department_id'])) {
            $department = HrmDepartment::find((int) $data['department_id']);
            if (! $department) {
                throw ValidationException::withMessages(['department_id' => 'Geçerli bir departman seçin.']);
            }
        }

        return [
            'title' => trim($data['title']), 'body' => trim($data['body']), 'department_id' => $department?->id,
            'publish_at' => ! empty($data['publish_at']) ? $data['publish_at'] : now(),
            'expires_at' => $data['expires_at'] ?? null,
        ];
    }

    /** Hedef kitledeki hesabı olan personele uygulama içi (ve e-posta özelliği açıksa e-posta) bildirimi. */
    private function notify(HrmAnnouncement $a, User $by): int
    {
        $query = HrmEmployee::query()->whereNotNull('membership_id')->where('status', HrmEmployee::STATUS_ACTIVE);
        if ($a->department_id) {
            $query->where('department_id', $a->department_id);
        }

        $userIds = $query->with('membership')->get()->pluck('membership.user_id')->filter()->unique()->reject(fn ($id) => $id === $by->id);
        $mail = $this->settings->featureEnabled('bildirim', 'eposta');
        $organization = $this->current->getOrFail();
        $sent = 0;

        foreach (User::whereIn('id', $userIds)->get() as $user) {
            try {
                $user->notify(new Announced($organization, $a->title, $mail));
                $sent++;
            } catch (\Throwable $e) {
                report($e);   // e-posta hatası duyuruyu bozmasın
            }
        }

        return $sent;
    }
}
