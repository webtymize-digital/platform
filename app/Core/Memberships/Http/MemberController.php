<?php

namespace App\Core\Memberships\Http;

use App\Core\Memberships\InvitationService;
use App\Core\Memberships\Models\Invitation;
use App\Core\Memberships\Models\Membership;
use App\Core\Tenancy\CurrentOrganization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Firma içinde kullanıcı yönetimi: /kullanicilar
 * Tüm sorgular global scope + RLS ile yalnızca bu firmanın kayıtlarını görür; yetkiler MemberPolicy'de.
 */
class MemberController
{
    public function __construct(
        private CurrentOrganization $current,
        private InvitationService $invitations,
    ) {}

    public function index(Request $request): View
    {
        $gate = $this->gate($request);
        $gate->authorize('members.view');

        $members = Membership::with('user:id,name,email')
            ->orderByRaw("case role when 'owner' then 0 when 'admin' then 1 else 2 end")
            ->orderBy('id')
            ->get()
            ->each(function (Membership $m) use ($gate) {
                $m->setAttribute('can_manage', $gate->allows('members.manage', [$m]));
                $m->setAttribute('can_toggle', $gate->allows('members.toggleStatus', [$m]));
            });

        $pending = Invitation::whereNull('accepted_at')->where('expires_at', '>', now())->latest('id')->get();

        $roleOptions = array_filter(
            Membership::ROLE_LABELS,
            fn ($role) => $gate->allows('members.invite', [$role]),
            ARRAY_FILTER_USE_KEY,
        );

        return view('core.members.index', [
            'organization' => $this->current->getOrFail(),
            'me' => $this->current->membership(),
            'members' => $members,
            'pending' => $pending,
            'roleOptions' => $roleOptions,
        ]);
    }

    public function invite(Request $request): RedirectResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'role' => ['required', Rule::in(array_keys(Membership::ROLE_LABELS))],
        ], [], ['email' => 'e-posta', 'role' => 'rol']);

        $this->gate($request)->authorize('members.invite', [$data['role']]);

        $existing = User::where('email', $data['email'])->first();
        if ($existing && Membership::where('user_id', $existing->id)->where('status', Membership::STATUS_ACTIVE)->exists()) {
            throw ValidationException::withMessages(['email' => 'Bu kişi zaten çalışma alanının üyesi.']);
        }

        $this->invitations->invite(
            $this->current->getOrFail(),
            $data['email'],
            $data['role'],
            ['invited_by_user_id' => $request->user('web')->id],
        );

        return back()->with('status', $data['email'].' adresine davet gönderildi.');
    }

    public function updateRole(Request $request, int $membership): RedirectResponse
    {
        $target = Membership::findOrFail($membership);
        $role = $request->validate(['role' => ['required', Rule::in(array_keys(Membership::ROLE_LABELS))]])['role'];

        $this->gate($request)->authorize('members.updateRole', [$target, $role]);

        $target->update(['role' => $role]);

        return back()->with('status', $target->user->name.' artık '.$target->roleLabel().'.');
    }

    public function toggleStatus(Request $request, int $membership): RedirectResponse
    {
        $target = Membership::findOrFail($membership);

        $this->gate($request)->authorize('members.toggleStatus', [$target]);

        $target->update(['status' => $target->isActive() ? Membership::STATUS_DISABLED : Membership::STATUS_ACTIVE]);

        return back()->with('status', $target->isActive()
            ? $target->user->name.' yeniden aktif.'
            : $target->user->name.' kapatıldı; bir sonraki işleminde oturumu sonlanacak.');
    }

    public function resendInvitation(Request $request, int $invitation): RedirectResponse
    {
        $invitation = Invitation::whereNull('accepted_at')->findOrFail($invitation);
        $this->gate($request)->authorize('invitations.manage', [$invitation]);

        $this->invitations->resend($invitation);

        return back()->with('status', $invitation->email.' adresine davet yeniden gönderildi.');
    }

    public function cancelInvitation(Request $request, int $invitation): RedirectResponse
    {
        $invitation = Invitation::whereNull('accepted_at')->findOrFail($invitation);
        $this->gate($request)->authorize('invitations.manage', [$invitation]);

        $invitation->delete();

        return back()->with('status', $invitation->email.' davetini iptal ettiniz; bağlantı artık çalışmaz.');
    }

    private function gate(Request $request)
    {
        return Gate::forUser($request->user('web'));
    }
}
