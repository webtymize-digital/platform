<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmReview;
use Modules\Hrm\Models\HrmReviewAnswer;
use Modules\Hrm\Models\HrmReviewCycle;
use Modules\Hrm\Models\HrmReviewForm;
use Modules\Hrm\Models\HrmReviewFormItem;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmAccess;
use Modules\Hrm\Support\HrmSettings;

/**
 * Modül 8: performans göstergeleri, değerlendirme dönemleri ve değerlendirmelerin doldurulması (özellik: degerlendirme).
 * Rota: /ik/performans
 *
 *  - Göstergeler, dönemler ve silme işlemleri yalnızca yönetim (tüm kapsam + güncelleme yetkisi) tarafından yönetilir.
 *  - Gösterge seti bir departmana bağlıdır; öz değerlendirme ve yönetici değerlendirmesi için ayrı gösterge listeleri vardır.
 *  - Dönem tek bir departman ve tek bir değerlendirme türü içindir (öz ya da performans/yönetici); aktifleştirilince yalnızca o departmanın
 *    personeline atanır. Dönemi aktifleştiren kişiye kendi dönemi atanmaz.
 *  - Bir değerlendirmeyi yalnızca atanan değerlendiren doldurur; gönderilen değerlendirme değiştirilemez. Pasif dönemde gönderilemez.
 *  - Puan her gösterge için 0–100; değerlendirmenin puanı gösterge ortalamasıdır.
 *  - Dönem listesi ve sonuçlar yalnızca yönetici kapsamındaki hesaplara açıktır; kullanıcı hesapları yalnızca kendi değerlendirmelerini görür.
 */
class ReviewController
{
    use AuthorizesHrm;

    public function __construct(private HrmAccess $access, private EmployeeAccess $scope, private HrmSettings $settings, private AuditLogger $audit) {}

    /** Modül giriş sayfası: açık olan ilk özelliğe yönlendirir. */
    public function home(Request $request): RedirectResponse|View
    {
        $this->allow($request, 'performans.view');

        foreach ([['degerlendirme', 'hrm.performans.mine'], ['geri_bildirim', 'hrm.performans.feedback.index']] as [$feature, $route]) {
            if ($this->settings->featureEnabled('performans', $feature)) {
                return redirect()->route($route);
            }
        }

        abort(404);
    }

    // ── Dönemler ──

    public function cycles(Request $request): View
    {
        $this->gate();
        $this->allow($request, 'performans.view');
        abort_unless($this->lead(), 403);

        $cycles = HrmReviewCycle::with(['form.department', 'department'])->withCount([
            'reviews as total_count', 'reviews as done_count' => fn ($q) => $q->where('status', 'submitted'),
        ])->orderByDesc('id')->paginate(20);

        return view('hrm::performans.cycles', [
            'cycles' => $cycles, 'manage' => $this->manage(),
            'forms' => HrmReviewForm::with('department')->where('is_active', true)->whereNotNull('department_id')->withCount('items')->get()->sortBy(fn ($f) => $f->displayName())->values(),
        ]);
    }

    public function storeCycle(Request $request): RedirectResponse
    {
        $this->gate();
        $this->requireManage($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'start_date' => ['required', 'date'], 'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'form_id' => ['required', 'integer'], 'type' => ['required', Rule::in(['self', 'manager'])],
        ], ['name.required' => 'Dönem adı gerekli.', 'form_id.required' => 'Departman seçin.', 'type.required' => 'Değerlendirme türünü seçin.', 'end_date.after_or_equal' => 'Bitiş tarihi başlangıçtan önce olamaz.']);

        $form = HrmReviewForm::with('items')->where('is_active', true)->whereNotNull('department_id')->find((int) $data['form_id']);
        if (! $form) {
            throw ValidationException::withMessages(['form_id' => 'Geçerli bir departman seçin.']);
        }
        if ($form->itemsFor($data['type'])->isEmpty()) {
            throw ValidationException::withMessages(['type' => "{$form->displayName()} için ".mb_strtolower(HrmReviewCycle::TYPE_LABELS[$data['type']]).' göstergesi yok. Önce Performans Göstergeleri sekmesinden ekleyin.']);
        }

        $cycle = HrmReviewCycle::create(['name' => trim($data['name']), 'start_date' => $data['start_date'], 'end_date' => $data['end_date'], 'form_id' => $form->id,
            'department_id' => $form->department_id, 'type' => $data['type'], 'created_by_user_id' => $request->user('web')->id]);
        $this->audit->tenant('hrm.employee_changed', "“{$cycle->name}” değerlendirme dönemi oluşturuldu.", $cycle, ['tur' => 'degerlendirme_donemi']);

        return back()->with('status', 'Dönem oluşturuldu. Aktifleştirdiğinizde değerlendirmeler atanır.');
    }

    /** Dönemi aktifleştirir: yalnızca seçilen departmanın personeline, yalnızca dönemin türünde değerlendirme atar. */
    public function openCycle(Request $request, int $id): RedirectResponse
    {
        $this->gate();
        $this->requireManage($request);
        $cycle = HrmReviewCycle::with('form.items')->findOrFail($id);

        if ($cycle->status === 'open') {
            throw ValidationException::withMessages(['cycle' => 'Dönem zaten aktif.']);
        }
        foreach ($cycle->reviewTypes() as $type) {
            if (! $cycle->form || $cycle->form->itemsFor($type)->isEmpty()) {
                throw ValidationException::withMessages(['cycle' => 'Dönemin '.mb_strtolower(HrmReview::TYPES[$type]).' göstergesi yok.']);
            }
        }

        $activator = $this->scope->own();
        $created = 0;
        DB::transaction(function () use ($cycle, $activator, &$created) {
            $cycle->update(['status' => 'open']);

            $people = HrmEmployee::where('status', 'active')->whereNull('archived_at')
                ->when($cycle->department_id, fn ($q) => $q->where('department_id', $cycle->department_id))
                ->when($activator, fn ($q) => $q->whereKeyNot($activator->id))   // dönemi aktifleştirene değerlendirme açılmaz
                ->get(['id', 'manager_id']);

            foreach ($people as $e) {
                if (in_array('self', $cycle->reviewTypes(), true)) {
                    $created += $this->ensureReview($cycle, $e->id, $e->id, 'self') ? 1 : 0;
                }
                if (in_array('manager', $cycle->reviewTypes(), true) && $e->manager_id && $e->manager_id !== $e->id) {
                    $created += $this->ensureReview($cycle, $e->id, $e->manager_id, 'manager') ? 1 : 0;
                }
            }
        });
        $this->audit->tenant('hrm.employee_changed', "“{$cycle->name}” değerlendirme dönemi aktifleştirildi ({$created} değerlendirme atandı).", $cycle, ['tur' => 'degerlendirme_donemi']);

        return back()->with('status', "Dönem aktifleştirildi, {$created} değerlendirme atandı.");
    }

    public function closeCycle(Request $request, int $id): RedirectResponse
    {
        $this->gate();
        $this->requireManage($request);
        $cycle = HrmReviewCycle::findOrFail($id);

        if ($cycle->status !== 'open') {
            throw ValidationException::withMessages(['cycle' => 'Yalnızca aktif dönem pasifleştirilebilir.']);
        }

        $cycle->update(['status' => 'closed']);
        $this->audit->tenant('hrm.employee_changed', "“{$cycle->name}” değerlendirme dönemi pasifleştirildi.", $cycle, ['tur' => 'degerlendirme_donemi']);

        return back()->with('status', 'Dönem pasifleştirildi.');
    }

    /** Dönemi, atanan değerlendirmeleri ve puanlarıyla birlikte siler. */
    public function destroyCycle(Request $request, int $id): RedirectResponse
    {
        $this->gate();
        $this->requireManage($request);
        $cycle = HrmReviewCycle::findOrFail($id);
        $name = $cycle->name;

        $cycle->delete();
        $this->audit->tenant('hrm.employee_changed', "“{$name}” değerlendirme dönemi silindi.", null, ['tur' => 'degerlendirme_donemi']);

        return back()->with('status', 'Dönem silindi.');
    }

    public function cycleShow(Request $request, int $id): View
    {
        $this->gate();
        $this->allow($request, 'performans.view');
        abort_unless($this->manage(), 403);
        $cycle = HrmReviewCycle::with(['form.department', 'department'])->findOrFail($id);

        return view('hrm::performans.cycle-show', [
            'cycle' => $cycle,
            'reviews' => HrmReview::with(['employee', 'reviewer'])->where('cycle_id', $cycle->id)->whereIn('type', array_keys(HrmReview::TYPES))->orderBy('status')->orderBy('employee_id')->limit(1000)->get(),
        ]);
    }

    // ── Performans göstergeleri ──

    public function indicators(Request $request): View
    {
        $this->gate();
        $this->allow($request, 'performans.view');
        abort_unless($this->manage(), 403);

        $forms = HrmReviewForm::with(['department', 'items'])->orderByDesc('is_active')->orderBy('name')->get();

        return view('hrm::performans.forms', [
            'forms' => $forms,
            'departments' => HrmDepartment::where('is_active', true)->whereNotIn('id', $forms->pluck('department_id')->filter()->all())->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function storeIndicator(Request $request): RedirectResponse
    {
        $this->gate();
        $this->requireManage($request);
        $data = $request->validate([
            'department_id' => ['required', 'integer'], 'description' => ['nullable', 'string', 'max:500'],
            'self_items' => ['nullable', 'string', 'max:5000'], 'manager_items' => ['nullable', 'string', 'max:5000'],
        ], ['department_id.required' => 'Departman seçin.']);

        $department = HrmDepartment::where('is_active', true)->find((int) $data['department_id']);
        if (! $department) {
            throw ValidationException::withMessages(['department_id' => 'Geçerli bir departman seçin.']);
        }
        if (HrmReviewForm::where(fn ($q) => $q->where('department_id', $department->id)->orWhere('name', $department->name))->exists()) {
            throw ValidationException::withMessages(['department_id' => 'Bu departman için gösterge seti zaten var. Aşağıdaki listeden düzenleyebilirsiniz.']);
        }
        $self = $this->lines((string) ($data['self_items'] ?? ''));
        $manager = $this->lines((string) ($data['manager_items'] ?? ''));
        if ($self === [] && $manager === []) {
            throw ValidationException::withMessages(['self_items' => 'En az bir gösterge yazın (her satıra bir gösterge).']);
        }

        $form = DB::transaction(function () use ($department, $data, $self, $manager) {
            $form = HrmReviewForm::create(['name' => $department->name, 'department_id' => $department->id, 'description' => trim((string) ($data['description'] ?? '')) ?: null]);
            $this->syncItems($form, 'self', $self);
            $this->syncItems($form, 'manager', $manager);

            return $form;
        });
        $this->audit->tenant('hrm.employee_changed', "“{$form->name}” performans göstergeleri oluşturuldu.", $form, ['tur' => 'performans_gostergesi']);

        return back()->with('status', 'Performans göstergeleri oluşturuldu.');
    }

    public function editIndicator(Request $request, int $id): View
    {
        $this->gate();
        $this->allow($request, 'performans.view');
        abort_unless($this->manage(), 403);
        $form = HrmReviewForm::with(['department', 'items'])->findOrFail($id);

        return view('hrm::performans.form-edit', [
            'form' => $form,
            'selfText' => $form->itemsFor('self')->pluck('title')->implode("\n"),
            'managerText' => $form->itemsFor('manager')->pluck('title')->implode("\n"),
        ]);
    }

    public function updateIndicator(Request $request, int $id): RedirectResponse
    {
        $this->gate();
        $this->requireManage($request);
        $form = HrmReviewForm::findOrFail($id);
        $data = $request->validate([
            'description' => ['nullable', 'string', 'max:500'], 'self_items' => ['nullable', 'string', 'max:5000'], 'manager_items' => ['nullable', 'string', 'max:5000'],
        ]);
        $self = $this->lines((string) ($data['self_items'] ?? ''));
        $manager = $this->lines((string) ($data['manager_items'] ?? ''));
        if ($self === [] && $manager === []) {
            throw ValidationException::withMessages(['self_items' => 'En az bir gösterge yazın (her satıra bir gösterge).']);
        }

        DB::transaction(function () use ($form, $data, $self, $manager) {
            $form->update(['description' => trim((string) ($data['description'] ?? '')) ?: null]);
            // Eski, her iki türde geçen göstergeler: puanlanmışsa arşive, değilse silinir; satırlar türe göre yeniden oluşur
            HrmReviewFormItem::where('form_id', $form->id)->whereNull('archived_at')->where('kind', 'both')->get()->each(fn ($i) => $this->removeItem($i));
            $this->syncItems($form, 'self', $self);
            $this->syncItems($form, 'manager', $manager);
        });
        $this->audit->tenant('hrm.employee_changed', "“{$form->name}” performans göstergeleri güncellendi.", $form, ['tur' => 'performans_gostergesi']);

        return redirect()->route('hrm.performans.indicators')->with('status', 'Göstergeler güncellendi.');
    }

    public function toggleIndicator(Request $request, int $id): RedirectResponse
    {
        $this->gate();
        $this->requireManage($request);
        $form = HrmReviewForm::findOrFail($id);
        $form->update(['is_active' => ! $form->is_active]);

        return back()->with('status', $form->is_active ? 'Göstergeler aktif edildi.' : 'Göstergeler pasif yapıldı.');
    }

    /** Göstergeleri siler; bir dönemde kullanılıyorsa önce o dönem silinmelidir (puanlar kazara kaybolmasın). */
    public function destroyIndicator(Request $request, int $id): RedirectResponse
    {
        $this->gate();
        $this->requireManage($request);
        $form = HrmReviewForm::findOrFail($id);

        if (HrmReviewCycle::where('form_id', $form->id)->exists()) {
            throw ValidationException::withMessages(['indicator' => 'Bu göstergeleri kullanan bir dönem var. Önce Dönemler sekmesinden o dönemi silin ya da göstergeleri Pasif Yap.']);
        }

        $name = $form->name;
        $form->delete();
        $this->audit->tenant('hrm.employee_changed', "“{$name}” performans göstergeleri silindi.", null, ['tur' => 'performans_gostergesi']);

        return back()->with('status', 'Göstergeler silindi.');
    }

    // ── Değerlendirmelerim ve doldurma ──

    public function mine(Request $request): View
    {
        $this->gate();
        $this->allow($request, 'performans.view');
        $own = $this->scope->own();

        $reviews = $own ? HrmReview::with(['employee', 'cycle'])->where('reviewer_id', $own->id)->whereIn('type', array_keys(HrmReview::TYPES))
            ->orderByRaw("case status when 'pending' then 0 else 1 end")->orderByDesc('id')->limit(200)->get() : collect();

        return view('hrm::performans.mine', ['reviews' => $reviews, 'own' => $own]);
    }

    public function fill(Request $request, int $id): View
    {
        $this->gate();
        $this->allow($request, 'performans.view');
        $review = $this->mineOrFail($id)->load(['employee', 'cycle.form.items', 'answers']);

        return view('hrm::performans.fill', ['review' => $review, 'items' => $review->cycle->form?->itemsFor($review->type) ?? collect(), 'answers' => $review->answers->keyBy('item_id'),
            'locked' => $review->status === 'submitted' || $review->cycle->status !== 'open']);
    }

    public function submit(Request $request, int $id): RedirectResponse
    {
        $this->gate();
        $this->allow($request, 'performans.view');
        $review = $this->mineOrFail($id)->load('cycle.form.items');

        if ($review->status === 'submitted') {
            throw ValidationException::withMessages(['review' => 'Bu değerlendirme gönderilmiş, değiştirilemez.']);
        }
        if ($review->cycle->status !== 'open') {
            throw ValidationException::withMessages(['review' => 'Dönem aktif değil, değerlendirme gönderilemez.']);
        }

        $items = $review->cycle->form?->itemsFor($review->type) ?? collect();
        $rules = ['comment' => ['nullable', 'string', 'max:5000'], 'scores' => ['required', 'array'], 'comments' => ['nullable', 'array']];
        foreach ($items as $item) {
            $rules["scores.{$item->id}"] = ['required', 'integer', 'between:0,100'];
            $rules["comments.{$item->id}"] = ['nullable', 'string', 'max:500'];
        }
        $data = $request->validate($rules, ['scores.required' => 'Tüm göstergelere puan girin.', 'scores.*.required' => 'Tüm göstergelere puan girin.', 'scores.*.integer' => 'Puan 0 ile 100 arasında tam sayı olmalı.', 'scores.*.between' => 'Puan 0 ile 100 arasında olmalı.']);

        DB::transaction(function () use ($review, $items, $data) {
            $total = 0;
            foreach ($items as $item) {
                $score = (int) $data['scores'][$item->id];
                $total += $score;
                HrmReviewAnswer::create(['review_id' => $review->id, 'item_id' => $item->id, 'score' => $score, 'comment' => trim((string) ($data['comments'][$item->id] ?? '')) ?: null]);
            }
            $review->update(['status' => 'submitted', 'submitted_at' => now(), 'comment' => trim((string) ($data['comment'] ?? '')) ?: null,
                'score' => $items->isEmpty() ? null : round($total / $items->count(), 2)]);
        });
        $this->audit->tenant('hrm.employee_changed', 'Bir performans değerlendirmesi gönderildi.', $review, ['tur' => 'degerlendirme']);

        return redirect()->route('hrm.performans.mine')->with('status', 'Değerlendirme gönderildi.');
    }

    // ── Yardımcılar ──

    private function mineOrFail(int $id): HrmReview
    {
        $own = $this->scope->own();
        abort_unless($own, 404);

        return HrmReview::where('reviewer_id', $own->id)->whereIn('type', array_keys(HrmReview::TYPES))->findOrFail($id);
    }

    private function ensureReview(HrmReviewCycle $cycle, int $employeeId, int $reviewerId, string $type): bool
    {
        $exists = HrmReview::where('cycle_id', $cycle->id)->where('employee_id', $employeeId)->where('reviewer_id', $reviewerId)->where('type', $type)->exists();
        if ($exists) {
            return false;
        }
        HrmReview::create(['cycle_id' => $cycle->id, 'employee_id' => $employeeId, 'reviewer_id' => $reviewerId, 'type' => $type, 'status' => 'pending']);

        return true;
    }

    /**
     * Bir türün göstergelerini satırlarla eşitler: aynı başlıklı gösterge korunur, yenisi eklenir, kalkan gösterge
     * puanlanmışsa arşivlenir (geçmiş sonuçlar bozulmaz), puanlanmamışsa silinir.
     *
     * @param  array<int,string>  $lines
     */
    private function syncItems(HrmReviewForm $form, string $kind, array $lines): void
    {
        $existing = HrmReviewFormItem::where('form_id', $form->id)->whereNull('archived_at')->where('kind', $kind)->get();
        $byTitle = $existing->keyBy(fn ($i) => mb_strtolower($i->title));
        $keep = [];

        foreach ($lines as $i => $line) {
            $item = $byTitle->get(mb_strtolower($line));
            if ($item && ! in_array($item->id, $keep, true)) {
                $item->update(['sort' => $i, 'title' => $line]);
                $keep[] = $item->id;
            } else {
                $keep[] = HrmReviewFormItem::create(['form_id' => $form->id, 'title' => $line, 'kind' => $kind, 'sort' => $i])->id;
            }
        }

        $existing->reject(fn ($i) => in_array($i->id, $keep, true))->each(fn ($i) => $this->removeItem($i));
    }

    private function removeItem(HrmReviewFormItem $item): void
    {
        HrmReviewAnswer::where('item_id', $item->id)->exists() ? $item->update(['archived_at' => now()]) : $item->delete();
    }

    /** @return array<int,string> */
    private function lines(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $l) {
            $l = mb_substr(trim($l), 0, 160);
            if ($l !== '' && ! in_array(mb_strtolower($l), array_map('mb_strtolower', $out), true)) {
                $out[] = $l;
            }
        }

        return $out;
    }

    private function requireManage(Request $request): void
    {
        $this->allow($request, 'performans.update');
        abort_unless($this->access->isAdmin() || $this->access->scope() === 'all', 403, 'Bu işlem için tüm personel kapsamında bir role sahip olmalısınız.');
    }

    private function manage(): bool
    {
        return $this->access->can('performans.update') && ($this->access->isAdmin() || $this->access->scope() === 'all');
    }

    /** Yönetici hesabı: yönetici ya da kapsamı kendisinden geniş olan hesap. Kullanıcı (yalnız kendisi) hesapları değil. */
    private function lead(): bool
    {
        return $this->access->isAdmin() || $this->access->scope() !== 'self';
    }

    private function gate(): void
    {
        abort_unless($this->settings->featureEnabled('performans', 'degerlendirme'), 404);
    }
}
