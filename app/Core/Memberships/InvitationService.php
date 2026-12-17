<?php

namespace App\Core\Memberships;

use App\Core\Memberships\Mail\InvitationMail;
use App\Core\Memberships\Models\Invitation;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Tenancy\OrganizationScope;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** Davet oluşturma ve yeniden gönderme. Hem panelden hem (Core 3'te) firma içinden kullanılır. */
class InvitationService
{
    /**
     * Adrese davet gönderir. Aynı adrese bekleyen bir davet varsa yenisi açılmaz,
     * o davetin kodu yenilenip tekrar gönderilir.
     */
    public function invite(Organization $organization, string $email, string $role, array $invitedBy = []): Invitation
    {
        $email = Str::lower(trim($email));

        $invitation = Invitation::withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $organization->id)
            ->where('email', $email)
            ->whereNull('accepted_at')
            ->latest('id')
            ->first();

        if (! $invitation) {
            $invitation = new Invitation(['organization_id' => $organization->id, 'email' => $email] + $invitedBy);
        }

        $invitation->role = $role;

        return $this->send($organization, $invitation);
    }

    /** Daveti yeni bir kodla tekrar gönderir; eski bağlantı çalışmaz. */
    public function resend(Invitation $invitation): Invitation
    {
        return $this->send($invitation->organization()->firstOrFail(), $invitation);
    }

    private function send(Organization $organization, Invitation $invitation): Invitation
    {
        $token = $invitation->issueToken();

        Mail::to($invitation->email)->send(new InvitationMail(
            organizationName: $organization->name,
            roleLabel: Membership::ROLE_LABELS[$invitation->role] ?? $invitation->role,
            url: $organization->url('/davet/'.$token),
            expiresAt: $invitation->expires_at->copy(),
        ));

        return $invitation;
    }
}
