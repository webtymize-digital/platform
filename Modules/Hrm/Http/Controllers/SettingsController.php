<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Support\Catalog;
use Modules\Hrm\Support\HrmSettings;

/** İK ayarları: modülleri ve modül içi özellikleri açıp kapatma. Modül kapatılınca kayıtlar silinmez. */
class SettingsController
{
    public function __construct(private HrmSettings $settings, private AuditLogger $audit) {}

    public function edit(Request $request): View
    {
        Gate::forUser($request->user('web'))->authorize('hrm', 'ayarlar.manage');

        return view('hrm::settings', ['settings' => $this->settings, 'modules' => Catalog::modules()]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::forUser($request->user('web'))->authorize('hrm', 'ayarlar.manage');

        $catalog = Catalog::modules();

        $data = $request->validate([
            'modules' => ['nullable', 'array'],
            'modules.*' => ['string', 'in:'.implode(',', array_keys($catalog))],
            'features' => ['nullable', 'array'],
            'features.*' => ['string'],
            'personnel_number_mode' => ['required', 'in:auto,manual'],
        ]);

        $wanted = array_values(array_unique($data['modules'] ?? []));

        if ($problems = HrmSettings::dependencyProblems($wanted)) {
            throw ValidationException::withMessages(['modules' => $problems]);
        }

        $features = [];
        $checked = array_flip($data['features'] ?? []);
        foreach ($catalog as $key => $module) {
            foreach (array_keys($module['features']) as $feature) {
                $features["{$key}.{$feature}"] = isset($checked["{$key}.{$feature}"]);
            }
        }

        $row = $this->settings->row();
        $before = ['modules' => array_keys(array_filter($row->modules ?? [])), 'personnel_number_mode' => $row->personnel_number_mode];

        $row->update([
            'modules' => array_fill_keys($wanted, true) + array_fill_keys(array_keys($catalog), false),
            'features' => $features,
            'personnel_number_mode' => $data['personnel_number_mode'],
        ]);

        $this->settings->forget();

        $this->audit->tenant('hrm.settings_updated', 'İK modül ve özellik ayarları güncellendi.', $row, [
            'onceki_moduller' => $before['modules'],
            'yeni_moduller' => $wanted,
            'onceki_personel_numarasi' => $before['personnel_number_mode'],
            'yeni_personel_numarasi' => $data['personnel_number_mode'],
        ]);

        return redirect()->route('hrm.settings.edit')->with('status', 'İK ayarları kaydedildi.');
    }
}
