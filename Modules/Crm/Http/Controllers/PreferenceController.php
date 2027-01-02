<?php

namespace Modules\Crm\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Crm\Models\UserPreference;
use Modules\Crm\Support\CrmAccess;

/** Kullanıcının kendi CRM bildirim tercihleri. */
class PreferenceController
{
    public function __construct(private CrmAccess $access) {}

    public function edit(): View
    {
        return view('crm::preferences', ['prefs' => UserPreference::forMembership((int) $this->access->membershipId())]);
    }

    public function update(Request $request): RedirectResponse
    {
        $id = (int) $this->access->membershipId();
        $prefs = UserPreference::forMembership($id);
        $prefs->fill([
            'notify_task_assigned' => $request->boolean('notify_task_assigned'),
            'notify_task_reminder' => $request->boolean('notify_task_reminder'),
            'notify_mail' => $request->boolean('notify_mail'),
        ])->save();

        return back()->with('status', 'Tercihler kaydedildi.');
    }
}
