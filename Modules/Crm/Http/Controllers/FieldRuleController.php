<?php

namespace Modules\Crm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Crm\Models\FieldRule;
use Modules\Crm\Support\CrmAccess;
use Modules\Crm\Support\FieldRules;

/** Ayarlar > Alanlar: potansiyel ve fırsat formlarında hangi alanların zorunlu ya da gizli olduğu (yalnızca yönetici). */
class FieldRuleController
{
    public function __construct(private CrmAccess $access, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        abort_unless($this->access->isAdmin(), 403);
        $entity = isset(FieldRules::ENTITIES[$request->query('tur')]) ? $request->query('tur') : 'opportunity';

        return view('crm::settings.fields', ['entity' => $entity, 'entities' => FieldRules::ENTITIES, 'fields' => FieldRules::FIELDS[$entity], 'rules' => app(FieldRules::class)]);
    }

    public function update(Request $request, string $entity): RedirectResponse
    {
        abort_unless($this->access->isAdmin(), 403);
        abort_unless(isset(FieldRules::FIELDS[$entity]), 404);

        $required = (array) $request->input('required', []);
        $hidden = (array) $request->input('hidden', []);
        foreach (FieldRules::FIELDS[$entity] as $field => $label) {
            $isHidden = isset($hidden[$field]);
            FieldRule::updateOrCreate(['entity' => $entity, 'field' => $field], ['hidden' => $isHidden, 'required' => isset($required[$field]) && ! $isHidden]);
        }
        $this->audit->tenant('crm.fields.updated', 'CRM alan ayarları güncellendi: '.FieldRules::ENTITIES[$entity]);

        return redirect()->route('crm.fields.index', ['tur' => $entity])->with('status', 'Alan ayarları kaydedildi.');
    }
}
