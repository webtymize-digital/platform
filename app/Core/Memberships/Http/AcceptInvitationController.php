<?php

namespace App\Core\Memberships\Http;

use App\Core\Audit\AuditLogger;
use App\Core\Authentication\Http\LoginController;
use App\Core\Memberships\Models\Invitation;
use App\Core\Memberships\Models\Membership;
use App\Core\Notifications\Messages\InvitationAccepted;
use App\Core\Tenancy\CurrentOrganization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Firma adresinde davet kabulü: /davet/{kod}
 * Davet yalnızca kendi firmasının adresinde bulunur (global scope + RLS); başka firmanın adresinde geçersizdir.
 */
class AcceptInvitationController
{
    public function __construct(private CurrentOrganization $current, private AuditLogger $audit) {}

    public function show(string $token): Response
    {
        $invitation = $this->findPending($token);

        if (! $invitation) {
            return response()->view('core.invitations.invalid', ['organization' => $this->current->getOrFail()], 410);
        }

        return response()->view('core.invitations.accept', [
            'organization' => $this->current->getOrFail(),
            'invitation' => $invitation,
            'hasAccount' => User::where('email', $invitation->email)->exists(),
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse|Response
    {
        $key = 'invitation|'.$this->current->id().'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw ValidationException::withMessages([
                'password' => 'Çok fazla deneme yapıldı. Lütfen '.RateLimiter::availableIn($key).' saniye sonra tekrar deneyin.',
            ]);
        }
        RateLimiter::hit($key, 60);

        $invitation = $this->findPending($token);

        if (! $invitation) {
            return response()->view('core.invitations.invalid', ['organization' => $this->current->getOrFail()], 410);
        }

        $user = User::where('email', $invitation->email)->first();
        $data = [];

        if ($user) {
            // Hesap zaten var: başkası daveti ele geçirip hesabı devralamasın diye mevcut şifre istenir
            $request->validate(['password' => ['required', 'string', 'max:200']], [], ['password' => 'şifre']);

            if (! Hash::check($request->input('password'), $user->password)) {
                throw ValidationException::withMessages(['password' => 'Şifre hatalı.']);
            }
        } else {
            $data = $request->validate([
                'name' => ['required', 'string', 'max:120'],
                'password' => ['required', 'string', 'min:10', 'max:200', 'confirmed'],
            ], [], ['name' => 'ad soyad', 'password' => 'şifre']);
        }

        DB::transaction(function () use (&$user, $invitation, $data) {
            if (! $user) {
                $user = User::create(['name' => $data['name'], 'email' => $invitation->email, 'password' => $data['password']]);
                // Davet bağlantısı e-postaya geldiği için adres doğrulanmış sayılır
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            // Üyelik yoksa açılır; kapatılmışsa davetle yeniden açılır
            $membership = Membership::firstOrNew(['user_id' => $user->id]);
            $membership->role = $invitation->role;
            $membership->status = Membership::STATUS_ACTIVE;
            $membership->save();

            // Davetle birlikte seçilen ürün erişimi (ör. hrm => manager) kabul edilince verilir
            foreach ((array) ($invitation->product_access ?? []) as $productKey => $productRole) {
                if (is_string($productKey) && in_array($productRole, array_keys(\App\Core\Permissions\Models\ProductAccess::ROLE_LABELS), true)) {
                    \App\Core\Permissions\Models\ProductAccess::updateOrCreate(
                        ['membership_id' => $membership->id, 'product_key' => $productKey],
                        ['role' => $productRole],
                    );
                }
            }

            $invitation->forceFill(['accepted_at' => now(), 'accepted_user_id' => $user->id])->save();
        });

        // Daveti firma içinden gönderen kişiye haber ver
        if ($invitation->invited_by_user_id && $inviter = User::find($invitation->invited_by_user_id)) {
            if (Membership::where('user_id', $inviter->id)->where('status', Membership::STATUS_ACTIVE)->exists()) {
                $inviter->notify(new InvitationAccepted($this->current->getOrFail(), $user->name, $invitation->email));
            }
        }

        $this->audit->tenant('invitation.accepted', $user->name.' daveti kabul etti ('.$invitation->roleLabel().')', $invitation, ['email' => $invitation->email], $user);

        RateLimiter::clear($key);
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put(LoginController::SESSION_KEY, $this->current->id());

        return redirect()->route('workspace.home');
    }

    /** Bu firmada, kullanılmamış ve süresi dolmamış davet (yoksa null). */
    private function findPending(string $token): ?Invitation
    {
        $invitation = Invitation::where('token_hash', Invitation::hashToken($token))->first();

        return $invitation?->isPending() ? $invitation : null;
    }
}
