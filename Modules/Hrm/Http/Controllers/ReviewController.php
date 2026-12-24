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
 * Modül 8: değerlendirme dönemleri, formlar ve değerlendirmelerin doldurulması (özellik: degerlendirme; 360 için derece_360).
 * Rota: /ik/performans
 *
 *  - Dönemler, formlar ve 360 atamaları yalnızca yönetim (tüm kapsam + güncelleme yetkisi) tarafından yönetilir.
 *  - Dönem açılınca her aktif personel için öz değerlendirme ve (yöneticisi varsa) yönetici değerlendirmesi oluşur.
 *  - Bir değerlendirmeyi yalnızca atanan değerlendiren doldurur; gönderilen değerlendirme değiştirilemez. Kapalı dönemde gönderilemez.
 *  - Puan her madde için 1–5; değerlendirmenin puanı madde ortalamasıdır.
 */
class ReviewController
{
    use AuthorizesHrm;

    public function __construct(private HrmAccess $access, private EmployeeAccess $scope, private HrmSettings $settings, private AuditLogger $audit) {}

    /** Modül giriş sayfası: açık olan ilk özelliğe yönlendirir. */
    public function home(Request $request): RedirectResponse|View
    {
        $this->allow($request, 'performans.view');

        foreach ([['hedef', 'hrm.performans.goals.index'], ['degerlendirme', 'hrm.performans.mine'], ['geri_bildirim', 'hrm.performans.feedback.index']] as [$feature, $route]) {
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

        $cycles = HrmReviewCycle::with('form')->withCount([
            'reviews as total_count', 'reviews as done_count' => fn ($q) => $q->where('status', 'submitted'),
        ])->orderByDesc('id')->paginate(20);

        return view('hrm::performans.cycles', [
            'cycles' => $cycles, 'forms' => HrmReviewForm::where('is_active', true)->withCount('items')->orderBy('name')->get(),
            'manage' => $this->manage(),
            'visibility' => $this->settings->row()->review_results_visibility ?? 'manager',
        ]);
    }

    public function storeCycle(Request $request): RedirectResponse
    {
        $this->gate();
        $this->requireManage($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'start_date' => ['required', 'date'], 'end_date' => ['required', 'date', 'after_or_equal:start_date'], 'form_id' => ['required', 'integer'],
        ], ['name.required' => 'Dönem adı gerekli.', 'form_id.required' => 'Değerlendirme formu seçin.', 'end_date.after_or_equal' => 'Bitiş tarihi başlangıçtan önce olamaz.']);

        $form = HrmReviewForm::where('is_active', true)->find((int) $data['form_id']);
        if (! $form) {
            throw ValidationException::withMessages(['form_id' => 'Geçerli bir form seçin.']);
        }

        $cycle = HrmReviewCycle::create(['name' => trim($data['name']), 'start_date' => $data['start_date'], 'end_date' => $data['end_date'], 'form_id' => $form->id, 'created_by_user_id' => $request->user('web')->id]);
        $this->audit->tenant('hrm.employee_changed', "“{$cycle->name}” değerlendirme dönemi oluşturuldu.", $cycle, ['tur' => 'degerlendirme_donemi']);

        return back()->with('status', 'Dönem oluşturuldu. Açtığınızda değerlendirmeler atanır.');
    }

    public function openCycle(Request $request, int $id): RedirectResponse
    {
        $this->gate();
        $this->requireManage($request);
        $cycle = HrmReviewCycle::with('form.items')->findOrFail($id);

        if ($cycle->status !== 'draft') {
            throw ValidationException::withMessages(['cycle' => 'Yalnızca taslak dönem açılabilir.']);
        }
        if (! $cycle->form || $cycle->form->items->isEmpty()) {
            throw ValidationException::withMessages(['cycle' => 'Dönemin formunda en az bir madde olmalı.']);
        }

        $created = 0;
        DB::transaction(function () use ($cycle, &$created) {
            $cycle->update(['status' => 'open']);

            HrmEmployee::where('status', 'active')->whereNull('archived_at')->get(['id', 'manager_id'])->each(function ($e) use ($cycle, &$created) {
                $created += $this->ensureReview($cycle, $e->id, $e->id, 'self') ? 1 : 0;
                if ($e->manager_id && $e->manager_id !== $e->id) {
                    $created += $this->ensureReview($cycle, $e->id, $e->manager_id, 'manager') ? 1 : 0;
                }
            });
        });
        $this->audit->tenant('hrm.employee_changed', "“{$cycle->name}” değerlendirme dönemi açıldı ({$created} değerlendirme atandı).", $cycle, ['tur' => 'degerlendirme_donemi']);

        return back()->with('status', "Dönem açıldı, {$created} değerlendirme atandı.");
    }

    public function closeCycle(Request $request, int $id): RedirectResponse
    {
        $this->gate();
        $this->requireManage($request);
        $cycle = HrmReviewCycle::findOrFail($id);

        if ($cycle->status !== 'open') {
            throw ValidationException::withMessages(['cycle' => 'Yalnızca açık dönem kapatılabilir.']);
        }

        $cycle->update(['status' => 'closed']);
        $this->audit->tenant('hrm.employee_changed', "“{$cycle->name}” değerlendirme dönemi kapatıldı.", $cycle, ['tur' => 'degerlendirme_donemi']);

        return back()->with('status', 'Dönem kapatıldı.');
    }

    /** 360: ekip arkadaşı ya da ast değerlendirmesi atar. */
    public function assign(Request $request, int $id): RedirectResponse
    {
        $this->gate();
        abort_unless($this->settings->featureEnabled('performans', 'derece_360'), 404);
        $this->requireManage($request);
        $cycle = HrmReviewCycle::findOrFail($id);

        $data = $request->validate([
            'employee_id' => ['required', 'integer'], 'reviewer_id' => ['required', 'integer'], 'type' => ['required', Rule::in(['peer', 'subordinate'])],
        ], ['employee_id.required' => 'Değerlendirilecek kişiyi seçin.', 'reviewer_id.required' => 'Değerlendireni seçin.']);

        if ($cycle->status !== 'open') {
            throw ValidationException::withMessages(['cycle' => 'Değerlendirme yalnızca açık döneme atanır.']);
        }
        if ((int) $data['employee_id'] === (int) $data['reviewer_id']) {
            throw ValidationException::withMessages(['reviewer_id' => 'Kişi kendini bu türde değerlendiremez.']);
        }

        $subject = HrmEmployee::where('status', 'active')->find((int) $data['employee_id']);
        $reviewer = HrmEmployee::where('status', 'active')->find((int) $data['reviewer_id']);
        if (! $subject || ! $reviewer) {
            throw ValidationException::withMessages(['employee_id' => 'Geçerli personel seçin.']);
        }

        if (! $this->ensureReview($cycle, $subject->id, $reviewer->id, $data['type'])) {
            throw ValidationException::withMessages(['reviewer_id' => 'Bu değerlendirme zaten atanmış.']);
        }
        $this->audit->tenant('hrm.employee_changed', "{$subject->fullName()} için 360 değerlendirmesi atandı.", $cycle, ['tur' => 'degerlendirme']);

        return back()->with('status', 'Değerlendirme atandı.');
    }

    public function cycleShow(Request $request, int $id): View
    {
        $this->gate();
        $this->allow($request, 'performans.view');
        abort_unless($this->manage(), 403);
        $cycle = HrmReviewCycle::with('form')->findOrFail($id);

        return view('hrm::performans.cycle-show', [
            'cycle' => $cycle,
            'reviews' => HrmReview::with(['employee', 'reviewer'])->where('cycle_id', $cycle->id)->orderBy('status')->orderBy('employee_id')->limit(1000)->get(),
            'employees' => HrmEmployee::where('status', 'active')->orderBy('first_name')->orderBy('last_name')->limit(1500)->get(),
            'threeSixty' => $this->settings->featureEnabled('performans', 'derece_360'),
        ]);
    }

    // ── Formlar ──

    public function forms(Request $request): View
    {
        $this->gate();
        $this->allow($request, 'performans.view');
        abort_unless($this->manage(), 403);

        return view('hrm::performans.forms', ['forms' => HrmReviewForm::with('items')->orderByDesc('is_active')->orderBy('name')->get()]);
    }

    public function storeForm(Request $request): RedirectResponse
    {
        $this->gate();
        $this->requireManage($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:500'], 'items' => ['required', 'string', 'max:5000']],
            ['name.required' => 'Form adı gerekli.', 'items.required' => 'En az bir madde yazın (her satıra bir madde).']);

        if (HrmReviewForm::where('name', $data['name'])->exists()) {
            throw ValidationException::withMessages(['name' => 'Bu adda bir form zaten var.']);
        }
        $lines = $this->lines($data['items']);
        if ($lines === []) {
            throw ValidationException::withMessages(['items' => 'En az bir madde yazın.']);
        }

        $form = DB::transaction(function () use ($data, $lines) {
            $form = HrmReviewForm::create(['name' => trim($data['name']), 'description' => trim((string) ($data['description'] ?? '')) ?: null]);
            foreach ($lines as $i => $line) {
                HrmReviewFormItem::create(['form_id' => $form->id, 'title' => $line, 'sort' => $i]);
            }

            return $form;
        });
        $this->audit->tenant('hrm.employee_changed', "“{$form->name}” değerlendirme formu oluşturuldu.", $form, ['tur' => 'degerlendirme_formu']);

        return back()->with('status', 'Form oluşturuldu.');
    }

    /** Forma madde ekler; kullanılmış maddeler silinmez (geçmiş puanlar bozulmasın). */
    public function addItems(Request $request, int $id): RedirectResponse
    {
        $this->gate();
        $this->requireManage($request);
        $form = HrmReviewForm::findOrFail($id);
        $lines = $this->lines($request->validate(['items' => ['required', 'string', 'max:5000']], ['items.required' => 'Madde yazın.'])['items']);
        $start = (int) $form->items()->max('sort') + 1;

        foreach ($lines as $i => $line) {
            HrmReviewFormItem::create(['form_id' => $form->id, 'title' => $line, 'sort' => $start + $i]);
        }
        $this->audit->tenant('hrm.employee_changed', "“{$form->name}” formuna madde eklendi.", $form, ['tur' => 'degerlendirme_formu']);

        return back()->with('status', 'Maddeler eklendi.');
    }

    public function toggleForm(Request $request, int $id): RedirectResponse
    {
        $this->gate();
        $this->requireManage($request);
        $form = HrmReviewForm::findOrFail($id);
        $form->update(['is_active' => ! $form->is_active]);

        return back()->with('status', $form->is_active ? 'Form aktif edildi.' : 'Form pasif yapıldı.');
    }

    // ── Değerlendirmelerim ve doldurma ──

    public function mine(Request $request): View
    {
        $this->gate();
        $this->allow($request, 'performans.view');
        $own = $this->scope->own();

        $reviews = $own ? HrmReview::with(['employee', 'cycle'])->where('reviewer_id', $own->id)->orderByRaw("case status when 'pending' then 0 else 1 end")->orderByDesc('id')->limit(200)->get() : collect();

        return view('hrm::performans.mine', ['reviews' => $reviews, 'own' => $own]);
    }

    public function fill(Request $request, int $id): View
    {
        $this->gate();
        $this->allow($request, 'performans.view');
        $review = $this->mineOrFail($id)->load(['employee', 'cycle.form.items', 'answers']);

        return view('hrm::performans.fill', ['review' => $review, 'items' => $review->cycle->form?->items ?? collect(), 'answers' => $review->answers->keyBy('item_id'),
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
            throw ValidationException::withMessages(['review' => 'Dönem açık değil, değerlendirme gönderilemez.']);
        }

        $items = $review->cycle->form?->items ?? collect();
        $rules = ['comment' => ['nullable', 'string', 'max:5000'], 'scores' => ['required', 'array'], 'comments' => ['nullable', 'array']];
        foreach ($items as $item) {
            $rules["scores.{$item->id}"] = ['required', 'integer', 'between:1,5'];
            $rules["comments.{$item->id}"] = ['nullable', 'string', 'max:500'];
        }
        $data = $request->validate($rules, ['scores.required' => 'Tüm maddeleri puanlayın.', 'scores.*.required' => 'Tüm maddeleri puanlayın.', 'scores.*.between' => 'Puan 1 ile 5 arasında olmalı.']);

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

        return HrmReview::where('reviewer_id', $own->id)->findOrFail($id);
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

    /** @return array<int,string> */
    private function lines(string $text): array
    {
        return array_values(array_filter(array_map(fn ($l) => mb_substr(trim($l), 0, 160), preg_split('/\R/u', $text) ?: []), fn ($l) => $l !== ''));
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

    private function gate(): void
    {
        abort_unless($this->settings->featureEnabled('performans', 'degerlendirme'), 404);
    }
}
