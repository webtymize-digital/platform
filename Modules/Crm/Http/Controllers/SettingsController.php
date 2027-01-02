<?php

namespace Modules\Crm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Crm\Models\CrmOption;
use Modules\Crm\Support\CrmAccess;

/** CRM ayarları: şirket kategorileri ve sektörler (yalnızca yönetici). Diğer alt sayfalar sonraki aşamalarda eklenir. */
class SettingsController
{
    public function __construct(private CrmAccess $access, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        abort_unless($this->access->isAdmin(), 403);
        $type = array_key_exists($request->query('tur'), CrmOption::TYPES) ? $request->query('tur') : CrmOption::TYPE_COMPANY_CATEGORY;

        return view('crm::settings.index', [
            'types' => CrmOption::TYPES, 'type' => $type,
            'options' => CrmOption::where('type', $type)->orderBy('position')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->access->isAdmin(), 403);
        $data = $request->validate(['type' => ['required', 'in:'.implode(',', array_keys(CrmOption::TYPES))], 'name' => ['required', 'string', 'max:120']]);
        if (CrmOption::where('type', $data['type'])->whereRaw('lower(name) = ?', [mb_strtolower($data['name'])])->exists()) {
            return back()->withErrors(['name' => 'Bu değer zaten var.'])->withInput();
        }
        $option = CrmOption::create($data + ['position' => (int) CrmOption::where('type', $data['type'])->max('position') + 1]);
        $this->audit->tenant('crm.option.created', "CRM ayar değeri eklendi: {$option->name}", $option);

        return redirect()->route('crm.settings.index', ['tur' => $data['type']])->with('status', 'Eklendi.');
    }

    public function update(Request $request, int $option): RedirectResponse
    {
        abort_unless($this->access->isAdmin(), 403);
        $option = CrmOption::findOrFail($option);
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);
        if (CrmOption::where('type', $option->type)->where('id', '!=', $option->id)->whereRaw('lower(name) = ?', [mb_strtolower($data['name'])])->exists()) {
            return back()->withErrors(['name' => 'Bu değer zaten var.']);
        }
        $option->update(['name' => $data['name'], 'is_active' => $request->boolean('is_active')]);
        $this->audit->tenant('crm.option.updated', "CRM ayar değeri güncellendi: {$option->name}", $option);

        return redirect()->route('crm.settings.index', ['tur' => $option->type])->with('status', 'Kaydedildi.');
    }

    public function destroy(int $option): RedirectResponse
    {
        abort_unless($this->access->isAdmin(), 403);
        $option = CrmOption::findOrFail($option);
        $type = $option->type;
        $option->delete();
        $this->audit->tenant('crm.option.deleted', "CRM ayar değeri silindi: {$option->name}");

        return redirect()->route('crm.settings.index', ['tur' => $type])->with('status', 'Silindi. Bu değeri kullanan kayıtlar değersiz kaldı.');
    }
}
