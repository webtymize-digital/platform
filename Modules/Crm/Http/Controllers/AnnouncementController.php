<?php

namespace Modules\Crm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Files\FileStorage;
use App\Core\Files\Models\StoredFile;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Modules\Crm\Models\Announcement;
use Modules\Crm\Models\AnnouncementRead;
use Modules\Crm\Support\CrmAccess;
use Modules\Crm\Support\Notifier;
use Symfony\Component\HttpFoundation\Response;

/**
 * CRM duyuruları. Okuma: bütün CRM kullanıcıları (yalnızca yayında olanlar). Yönetim: yöneticiler.
 * Yayına girince kullanıcılara bildirim gider (zamanlanmış duyurular için zamanlayıcı gönderir).
 */
class AnnouncementController
{
    public function __construct(private CrmAccess $access, private AuditLogger $audit, private FileStorage $files) {}

    public function index(): View
    {
        $list = Announcement::live()->orderByDesc('publish_at')->orderByDesc('id')->paginate(15);
        $read = AnnouncementRead::where('membership_id', $this->access->membershipId())->whereIn('announcement_id', collect($list->items())->pluck('id'))->pluck('announcement_id')->all();

        return view('crm::announcements.index', ['list' => $list, 'read' => $read, 'isAdmin' => $this->access->isAdmin()]);
    }

    public function show(int $id): View
    {
        $a = $this->visible($id);
        if ($a->state() === 'live') {
            AnnouncementRead::firstOrCreate(['announcement_id' => $a->id, 'membership_id' => $this->access->membershipId()], ['read_at' => now()]);
        }

        return view('crm::announcements.show', ['a' => $a->load('author.user:id,name'), 'isAdmin' => $this->access->isAdmin()]);
    }

    public function image(int $id): Response
    {
        $a = $this->visible($id);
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

    public function manage(): View
    {
        $this->admin();
        $list = Announcement::with('author.user:id,name')->orderByDesc('publish_at')->orderByDesc('id')->paginate(20);
        $reads = AnnouncementRead::whereIn('announcement_id', collect($list->items())->pluck('id'))->selectRaw('announcement_id, count(*) as c')->groupBy('announcement_id')->pluck('c', 'announcement_id');

        return view('crm::announcements.manage', ['list' => $list, 'reads' => $reads, 'audience' => $this->access->assignableMemberships()->count()]);
    }

    public function create(): View
    {
        $this->admin();

        return view('crm::announcements.form', ['a' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->admin();
        $data = $this->validated($request);
        $imageId = $request->hasFile('image') ? $this->files->store($request->file('image'))->id : null;

        $a = Announcement::create($data + ['image_file_id' => $imageId, 'created_by_membership_id' => $this->access->membershipId()]);
        $this->audit->tenant('crm.announcement.created', "“{$a->title}” duyurusu oluşturuldu.", $a);
        $sent = $this->notifyIfLive($a);

        return redirect()->route('crm.announcements.manage')->with('status', $sent > 0 ? "Duyuru yayınlandı, {$sent} kişiye bildirim gitti." : 'Duyuru kaydedildi.');
    }

    public function edit(int $id): View
    {
        $this->admin();

        return view('crm::announcements.form', ['a' => Announcement::findOrFail($id)]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->admin();
        $a = Announcement::findOrFail($id);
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
        $this->audit->tenant('crm.announcement.updated', "“{$a->title}” duyurusu güncellendi.", $a);
        $this->notifyIfLive($a->refresh());

        return redirect()->route('crm.announcements.manage')->with('status', 'Duyuru güncellendi.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $this->admin();
        $a = Announcement::findOrFail($id);
        if ($a->image_file_id && ($f = StoredFile::find($a->image_file_id))) {
            $this->files->delete($f);
        }
        $this->audit->tenant('crm.announcement.deleted', "“{$a->title}” duyurusu silindi.");
        $a->delete();

        return redirect()->route('crm.announcements.manage')->with('status', 'Duyuru silindi.');
    }

    // ── Yardımcılar ──

    private function admin(): void
    {
        abort_unless($this->access->isAdmin(), 403);
    }

    /** Yöneticiler her duyuruyu (zamanlanmış/süresi dolmuş dahil), diğerleri yalnızca yayındakileri görür. */
    private function visible(int $id): Announcement
    {
        $query = Announcement::query();
        if (! $this->access->isAdmin()) {
            $query->live();
        }

        return $query->findOrFail($id);
    }

    private function notifyIfLive(Announcement $a): int
    {
        if ($a->notified_at !== null || $a->state() !== 'live') {
            return 0;
        }
        $a->forceFill(['notified_at' => now()])->save();

        return app(Notifier::class)->announced($a, $this->access->membershipId());
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:10000'],
            'publish_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'expires_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], ['title.required' => 'Başlık gerekli.', 'body.required' => 'İçerik gerekli.', 'image.mimes' => 'Görsel jpg, png ya da webp olmalı.', 'image.max' => 'Görsel en fazla 5 MB olabilir.']);

        $utc = fn (?string $v) => $v ? Carbon::createFromFormat('Y-m-d\TH:i', $v, 'Europe/Istanbul')->setTimezone(config('app.timezone')) : null;
        $publish = $utc($data['publish_at'] ?? null) ?? now();
        $expires = $utc($data['expires_at'] ?? null);
        if ($expires && $expires->lte($publish)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['expires_at' => 'Son görüntülenme tarihi yayın tarihinden sonra olmalı.']);
        }

        return ['title' => trim($data['title']), 'body' => trim($data['body']), 'publish_at' => $publish, 'expires_at' => $expires];
    }
}
