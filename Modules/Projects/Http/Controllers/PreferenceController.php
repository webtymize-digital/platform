<?php

namespace Modules\Projects\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use App\Core\Memberships\Models\Membership;
use App\Core\Tenancy\CurrentOrganization;
use Modules\Projects\Models\ProjectUserPreference;
use Modules\Projects\Support\ProjectsAccess;

/** Kullanıcının kendi bildirim tercihleri ve ana sayfa kartları. Herkes yalnızca kendi tercihini görür ve değiştirir. */
class PreferenceController
{
    public function __construct(private ProjectsAccess $access, private CurrentOrganization $current) {}

    private function isOwner(): bool
    {
        return $this->access->membership()?->role === Membership::ROLE_OWNER;
    }

    public function edit(): View
    {
        return view('projects::preferences', [
            'prefs' => ProjectUserPreference::forMembership((int) $this->access->membershipId()),
            'isOwner' => $this->isOwner(),
            'mailEnabled' => (bool) (($this->current->getOrFail()->settings ?? [])['notification_mail'] ?? false),
        ]);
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
            'due_days' => (int) $data['due_days'],
        ]);

        // E-posta bildirimleri tüm kullanıcılar için tek anahtardır; yalnızca firma sahibi değiştirir
        if ($this->isOwner() && $request->has('mail_toggle')) {
            $organization = $this->current->getOrFail();
            $organization->update(['settings' => array_merge($organization->settings ?? [], ['notification_mail' => $request->boolean('org_mail')])]);
        }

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
