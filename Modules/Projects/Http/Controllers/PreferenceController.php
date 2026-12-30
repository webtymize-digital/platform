<?php

namespace Modules\Projects\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Projects\Models\ProjectUserPreference;
use Modules\Projects\Support\ProjectsAccess;

/** Kullanıcının kendi bildirim tercihleri ve ana sayfa kartları. Herkes yalnızca kendi tercihini görür ve değiştirir. */
class PreferenceController
{
    public function __construct(private ProjectsAccess $access) {}

    public function edit(): View
    {
        return view('projects::preferences', ['prefs' => ProjectUserPreference::forMembership((int) $this->access->membershipId())]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['due_days' => ['required', 'integer', 'min:0', 'max:14']]);
        $mid = (int) $this->access->membershipId();
        abort_if($mid === 0, 403);

        ProjectUserPreference::updateOrCreate(['membership_id' => $mid], [
            'notify_assigned' => $request->boolean('notify_assigned'),
            'notify_commented' => $request->boolean('notify_commented'),
            'notify_due' => $request->boolean('notify_due'),
            'notify_added' => $request->boolean('notify_added'),
            'notify_mail' => $request->boolean('notify_mail'),
            'due_days' => (int) $data['due_days'],
        ]);

        return redirect()->route('projects.preferences.edit')->with('status', 'Tercihleriniz kaydedildi.');
    }

    /** Ana sayfada gösterilecek kartları kaydeder (işaretlenmeyenler gizlenir). */
    public function updateCards(Request $request): RedirectResponse
    {
        $mid = (int) $this->access->membershipId();
        abort_if($mid === 0, 403);
        $shown = collect((array) $request->input('cards', []))->intersect(array_keys(ProjectUserPreference::CARDS));
        $hidden = collect(array_keys(ProjectUserPreference::CARDS))->diff($shown)->values()->all();

        ProjectUserPreference::updateOrCreate(['membership_id' => $mid], ['hidden_cards' => $hidden]);

        return redirect()->route('projects.home')->with('status', 'Ana sayfa kartlarınız kaydedildi.');
    }
}
