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
    public function invite(Organization $organization, string $email, string $role, array $invitedBy = [], ?string $productHost = null): Invitation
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
        if (array_key_exists('product_access', $invitedBy)) {
            $invitation->product_access = $invitedBy['product_access'];
        }

        return $this->send($organization, $invitation, $productHost);
    }

    /** Daveti yeni bir kodla tekrar gönderir; eski bağlantı çalışmaz. */
    public function resend(Invitation $invitation, ?string $productHost = null): Invitation
    {
        return $this->send($invitation->organization()->firstOrFail(), $invitation, $productHost);
    }

    private function send(Organization $organization, Invitation $invitation, ?string $productHost = null): Invitation
    {
        $token = $invitation->issueToken();

        Mail::to($invitation->email)->send(new InvitationMail(
            organizationName: $organization->name,
            roleLabel: Membership::ROLE_LABELS[$invitation->role] ?? $invitation->role,
            url: $productHost ? $organization->productUrl($productHost, '/davet/'.$token) : $organization->url('/davet/'.$token),
            expiresAt: $invitation->expires_at->copy(),
            productName: $productHost ? config('platform.product_names')[$productHost] ?? null : null,
        ));

        return $invitation;
    }
}
