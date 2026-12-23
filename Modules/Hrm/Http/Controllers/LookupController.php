<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmBranch;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmJobTitle;
use Modules\Hrm\Models\HrmPosition;
use Modules\Hrm\Support\HrmSettings;

/**
 * Pozisyonlar, iş unvanları ve şubeler: aynı yapıda basit listeler.
 * Departman, pozisyon ve iş unvanı birbirinin yerine kullanılmaz; üçü ayrı kavramdır.
 * Rota: /ik/organizasyon/liste/{pozisyonlar|unvanlar|subeler}
 */
class LookupController
{
    use AuthorizesHrm;

    private const TYPES = [
        'pozisyonlar' => ['model' => HrmPosition::class, 'table' => 'hrm_positions', 'title' => 'Pozisyonlar', 'one' => 'Pozisyon', 'tur' => 'pozisyon'],
        'unvanlar' => ['model' => HrmJobTitle::class, 'table' => 'hrm_job_titles', 'title' => 'İş unvanları', 'one' => 'İş unvanı', 'tur' => 'iş unvanı'],
        'subeler' => ['model' => HrmBranch::class, 'table' => 'hrm_branches', 'title' => 'Şubeler ve lokasyonlar', 'one' => 'Şube', 'tur' => 'şube', 'feature' => 'sube'],
    ];

    public function __construct(private CurrentOrganization $current, private AuditLogger $audit, private HrmSettings $settings) {}

    public function index(string $type): View
    {
        $def = $this->definition($type);

        return view('hrm::organizasyon.lookup', [
            'type' => $type,
            'def' => $def,
            'items' => $def['model']::orderByDesc('is_active')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        $def = $this->definition($type);
        $this->allow($request, 'organizasyon.create');

        $item = $def['model']::create($this->validated($request, $type, $def, null) + ['is_active' => true]);

        $this->log($def, "“{$item->name}” ".$def['tur'].' olarak eklendi.', $item, null, $this->snapshot($item));

        return redirect()->route('hrm.organizasyon.liste.index', ['type' => $type])->with('status', $def['one'].' eklendi.');
    }

    public function update(Request $request, string $type, int $id): RedirectResponse
    {
        $def = $this->definition($type);
        $this->allow($request, 'organizasyon.update');

        $item = $def['model']::findOrFail($id);
        $before = $this->snapshot($item);

        $item->update($this->validated($request, $type, $def, $item));

        $this->log($def, "“{$item->name}” ".$def['tur'].' güncellendi.', $item, $before, $this->snapshot($item));

        return redirect()->route('hrm.organizasyon.liste.index', ['type' => $type])->with('status', $def['one'].' güncellendi.');
    }

    public function toggle(Request $request, string $type, int $id): RedirectResponse
    {
        $def = $this->definition($type);
        $this->allow($request, 'organizasyon.update');

        $item = $def['model']::findOrFail($id);
        $before = $this->snapshot($item);
        $item->update(['is_active' => ! $item->is_active]);

        $this->log($def, "“{$item->name}” ".$def['tur'].($item->is_active ? ' aktif' : ' pasif').' yapıldı.', $item, $before, $this->snapshot($item));

        return redirect()->route('hrm.organizasyon.liste.index', ['type' => $type])->with('status', 'Durum güncellendi.');
    }

    public function destroy(Request $request, string $type, int $id): RedirectResponse
    {
        $def = $this->definition($type);
        $this->allow($request, 'organizasyon.delete');

        $item = $def['model']::findOrFail($id);

        $column = ['pozisyonlar' => 'position_id', 'unvanlar' => 'job_title_id', 'subeler' => 'branch_id'][$type];
        if (HrmEmployee::where($column, $item->id)->exists()) {
            throw ValidationException::withMessages(['name' => "Bu {$def['tur']} personel kayıtlarında kullanıldığı için silinemez. Silmek yerine pasif yapabilirsiniz."]);
        }

        $before = $this->snapshot($item);
        $name = $item->name;
        $item->delete();

        $this->log($def, "“{$name}” ".$def['tur'].' silindi.', null, $before, null);

        return redirect()->route('hrm.organizasyon.liste.index', ['type' => $type])->with('status', $def['one'].' silindi.');
    }

    private function definition(string $type): array
    {
        abort_unless(isset(self::TYPES[$type]), 404);

        $def = self::TYPES[$type];

        if (isset($def['feature'])) {
            abort_unless($this->settings->featureEnabled('organizasyon', $def['feature']), 404);
        }

        return $def;
    }

    private function validated(Request $request, string $type, array $def, ?Model $item): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:120', Rule::unique($def['table'], 'name')->where('organization_id', $this->current->id())->ignore($item?->id)],
            'description' => ['nullable', 'string', 'max:500'],
        ];

        if ($type === 'subeler') {
            $rules += ['city' => ['nullable', 'string', 'max:80'], 'address' => ['nullable', 'string', 'max:255']];
        }

        $data = $request->validate($rules, ['name.unique' => 'Bu adla kayıt zaten var.']);
        $data['name'] = trim($data['name']);

        return $data;
    }

    private function snapshot(Model $m): array
    {
        return array_filter([
            'ad' => $m->name,
            'aciklama' => $m->description,
            'sehir' => $m->city ?? null,
            'adres' => $m->address ?? null,
            'aktif' => (bool) $m->is_active,
        ], fn ($v) => $v !== null);
    }

    private function log(array $def, string $description, ?Model $subject, ?array $before, ?array $after): void
    {
        $this->audit->tenant('hrm.org_changed', $description, $subject, ['tur' => $def['tur'], 'onceki' => $before, 'yeni' => $after]);
    }
}
