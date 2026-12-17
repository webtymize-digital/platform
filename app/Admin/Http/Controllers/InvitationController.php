<?php

namespace App\Admin\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Memberships\InvitationService;
use App\Core\Memberships\Models\Invitation;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Tenancy\OrganizationScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Panel: firmaya sahip daveti gönderme ve daveti yeniden gönderme. */
class InvitationController
{
    public function __construct(private InvitationService $invitations) {}

    public function store(Request $request, Organization $organization): RedirectResponse
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $email = $request->validate(['email' => ['required', 'email', 'max:254']], [], ['email' => 'e-posta'])['email'];

        $invitation = $this->invitations->invite($organization, $email, Membership::ROLE_OWNER, ['invited_by_admin_id' => $request->user('admin')->id]);
        app(AuditLogger::class)->panel('invitation.sent', $organization->name.' için '.$email.' adresine sahip daveti gönderdi', $invitation, ['organization_id' => $organization->id]);

        return back()->with('status', $email.' adresine sahip daveti gönderildi.');
    }

    public function resend(Organization $organization, int $invitation): RedirectResponse
    {
        // Panelde firma bağlamı yok: davet, firmaya ait olduğu kontrol edilerek elle bulunur
        $invitation = Invitation::withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $organization->id)
            ->findOrFail($invitation);

        if ($invitation->isAccepted()) {
            return back()->with('status', 'Bu davet zaten kabul edilmiş.');
        }

        $this->invitations->resend($invitation);
        app(AuditLogger::class)->panel('invitation.resent', $organization->name.' için '.$invitation->email.' davetini yeniden gönderdi', $invitation, ['organization_id' => $organization->id]);

        return back()->with('status', $invitation->email.' adresine davet yeniden gönderildi. Eski bağlantı artık çalışmaz.');
    }
}
