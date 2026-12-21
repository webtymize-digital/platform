<?php

namespace App\Admin\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Authentication\Mail\PasswordResetMail;
use App\Core\Memberships\Models\Membership;
use App\Core\Organizations\Models\Organization;
use App\Core\Tenancy\OrganizationScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;

/**
 * Panel: firmanın bir üyesine şifre sıfırlama e-postası gönderir.
 * Şifreler özet (hash) olarak saklanır, görüntülenemez ve panelden belirlenmez; kullanıcı bağlantıdan kendi şifresini seçer.
 * Bağlantı firmanın kendi adresiyle gider, 60 dakika geçerlidir ve tek kullanımlıktır.
 */
class MemberPasswordController
{
    public function __construct(private AuditLogger $audit) {}

    public function send(Organization $organization, int $membership): RedirectResponse
    {
        // Panelde firma bağlamı yok: üyelik, firmaya ait olduğu kontrol edilerek elle bulunur
        $member = Membership::withoutGlobalScope(OrganizationScope::class)
            ->with('user')
            ->where('organization_id', $organization->id)
            ->findOrFail($membership);

        if (! $member->isActive()) {
            return back()->withErrors(['reset' => 'Bu kullanıcının üyeliği kapalı, şifre bağlantısı gönderilmedi.']);
        }

        $user = $member->user;
        $broker = Password::broker();

        if ($broker->getRepository()->recentlyCreatedToken($user)) {
            return back()->withErrors(['reset' => 'Bu kullanıcıya az önce bir bağlantı gönderildi. Bir dakika sonra tekrar deneyin.']);
        }

        $token = $broker->createToken($user);
        Mail::to($user->email)->send(new PasswordResetMail(
            organizationName: $organization->name,
            userName: $user->name,
            url: $organization->url('/sifre-sifirla/'.$token.'?email='.urlencode($user->email)),
            expiresInMinutes: (int) config('auth.passwords.users.expire', 60),
        ));

        $this->audit->panel('member.password_reset_sent', $organization->name.' firmasında '.$user->email.' için şifre sıfırlama e-postası gönderdi', $member, ['organization_id' => $organization->id]);

        return back()->with('status', $user->email.' adresine şifre sıfırlama bağlantısı gönderildi (60 dakika geçerli).');
    }
}
