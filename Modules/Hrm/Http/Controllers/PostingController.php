<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmDepartment;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmJobPosting;
use Modules\Hrm\Models\HrmPosition;

/** Modül 5.1: iş ilanları. Rota: /ik/ise-alim/ilanlar. Başvurusu olan ilan silinmez, kapatılır. */
class PostingController
{
    use AuthorizesHrm;

    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $this->allow($request, 'ise_alim.view');
        $status = (string) $request->query('durum', 'all');
        $query = HrmJobPosting::with(['department', 'position'])->withCount([
            'applications as total_count',
            'applications as open_count' => fn ($q) => $q->where('outcome', 'open'),
        ]);

        if (array_key_exists($status, HrmJobPosting::STATUS_LABELS)) {
            $query->where('status', $status);
        } else {
            $status = 'all';
        }

        return view('hrm::ise_alim.postings', [
            'postings' => $query->orderByRaw("case status when 'open' then 0 when 'paused' then 1 when 'draft' then 2 else 3 end")->orderByDesc('id')->paginate(25)->withQueryString(),
            'status' => $status,
            'canCreate' => $this->can('ise_alim.create'),
            'canUpdate' => $this->can('ise_alim.update'),
            'canDelete' => $this->can('ise_alim.delete'),
        ]);
    }

    public function create(Request $request): View
    {
        $this->allow($request, 'ise_alim.create');

        return view('hrm::ise_alim.posting-form', $this->formData(null));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->allow($request, 'ise_alim.create');
        $data = $this->validated($request);

        $posting = HrmJobPosting::create($data + ['created_by_user_id' => $request->user('web')->id]);
        $this->audit->tenant('hrm.employee_changed', "“{$posting->title}” iş ilanı oluşturuldu.", $posting, ['tur' => 'ilan']);

        return redirect()->route('hrm.ise_alim.postings.index')->with('status', 'İlan oluşturuldu.');
    }

    public function edit(Request $request, int $id): View
    {
        $this->allow($request, 'ise_alim.update');

        return view('hrm::ise_alim.posting-form', $this->formData(HrmJobPosting::findOrFail($id)));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'ise_alim.update');
        $posting = HrmJobPosting::findOrFail($id);
        $posting->update($this->validated($request));
        $this->audit->tenant('hrm.employee_changed', "“{$posting->title}” iş ilanı güncellendi.", $posting, ['tur' => 'ilan']);

        return redirect()->route('hrm.ise_alim.postings.index')->with('status', 'İlan güncellendi.');
    }

    public function setStatus(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'ise_alim.update');
        $posting = HrmJobPosting::findOrFail($id);
        $to = $request->validate(['status' => ['required', Rule::in(array_keys(HrmJobPosting::STATUS_LABELS))]])['status'];

        $update = ['status' => $to];
        if ($to === 'open' && $posting->posted_at === null) {
            $update['posted_at'] = today()->toDateString();
        }
        $posting->update($update);
        $this->audit->tenant('hrm.employee_changed', "“{$posting->title}” ilanının durumu “".HrmJobPosting::STATUS_LABELS[$to]."” yapıldı.", $posting, ['tur' => 'ilan']);

        return back()->with('status', 'İlan durumu güncellendi.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'ise_alim.delete');
        $posting = HrmJobPosting::findOrFail($id);

        if ($posting->applications()->exists()) {
            throw ValidationException::withMessages(['posting' => 'Başvurusu olan ilan silinemez. İlanı kapatın.']);
        }

        $posting->delete();
        $this->audit->tenant('hrm.employee_changed', "“{$posting->title}” iş ilanı silindi.", null, ['tur' => 'ilan']);

        return back()->with('status', 'İlan silindi.');
    }

    private function formData(?HrmJobPosting $posting): array
    {
        return [
            'posting' => $posting,
            'departments' => HrmDepartment::where('is_active', true)->orderBy('name')->get(),
            'positions' => HrmPosition::orderBy('name')->get(),
            'types' => HrmEmployee::EMPLOYMENT_TYPES,
        ];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'department_id' => ['nullable', 'integer'], 'position_id' => ['nullable', 'integer'],
            'description' => ['nullable', 'string', 'max:10000'], 'requirements' => ['nullable', 'string', 'max:10000'],
            'employment_type' => ['nullable', Rule::in(array_keys(HrmEmployee::EMPLOYMENT_TYPES))],
            'location' => ['nullable', 'string', 'max:150'],
            'posted_at' => ['nullable', 'date'], 'deadline' => ['nullable', 'date', 'after_or_equal:posted_at'],
            'status' => ['required', Rule::in(array_keys(HrmJobPosting::STATUS_LABELS))],
            'openings' => ['required', 'integer', 'between:1,999'],
        ], ['title.required' => 'İlan başlığı gerekli.', 'deadline.after_or_equal' => 'Son başvuru tarihi ilan tarihinden önce olamaz.', 'openings.required' => 'Açık pozisyon sayısı gerekli.']);

        if (! empty($data['department_id']) && ! HrmDepartment::whereKey($data['department_id'])->exists()) {
            throw ValidationException::withMessages(['department_id' => 'Geçerli bir departman seçin.']);
        }
        if (! empty($data['position_id']) && ! HrmPosition::whereKey($data['position_id'])->exists()) {
            throw ValidationException::withMessages(['position_id' => 'Geçerli bir pozisyon seçin.']);
        }

        foreach (['department_id', 'position_id', 'employment_type', 'description', 'requirements', 'location', 'posted_at', 'deadline'] as $k) {
            $data[$k] = ($data[$k] ?? '') === '' ? null : $data[$k];
        }

        return $data;
    }

    private function can(string $p): bool
    {
        return app(\Modules\Hrm\Support\HrmAccess::class)->can($p);
    }
}
