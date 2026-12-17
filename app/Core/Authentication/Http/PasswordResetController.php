<?php

namespace App\Core\Authentication\Http;

use App\Core\Audit\AuditLogger;
use App\Core\Authentication\Mail\PasswordResetMail;
use App\Core\Tenancy\CurrentOrganization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Şifremi unuttum (/sifremi-unuttum) ve yeni şifre belirleme (/sifre-sifirla/{token}).
 *
 * - Bağlantı yalnızca bu firmanın aktif üyelerine ve bu firmanın adresiyle gönderilir.
 * - Yanıt her durumda aynıdır: e-postanın kayıtlı olup olmadığı belli edilmez.
 * - Kod veritabanında özet olarak tutulur, 60 dakika geçerlidir ve tek kullanımlıktır (Laravel şifre aracısı).
 */
class PasswordResetController
{
    private const SENT_MESSAGE = 'Bu e-posta adresi çalışma alanında kayıtlıysa şifre sıfırlama bağlantısı gönderildi. Gelen kutunuzu (ve istenmeyen klasörünü) kontrol edin.';

    public function __construct(private CurrentOrganization $current, private AuditLogger $audit) {}

    public function request(): View
    {
        return view('core.auth.forgot-password', ['organization' => $this->current->getOrFail()]);
    }

    public function send(Request $request): RedirectResponse
    {
        $email = Str::lower(trim((string) $request->validate(['email' => ['required', 'email', 'max:254']], [], ['email' => 'e-posta'])['email']));

        $key = 'password-reset|'.$this->current->id().'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Çok fazla istek yapıldı. Lütfen '.RateLimiter::availableIn($key).' saniye sonra tekrar deneyin.']);
        }
        RateLimiter::hit($key, 300);

        $organization = $this->current->getOrFail();
        $user = User::where('email', $email)->first();
        $broker = Password::broker();

        // Yalnızca bu firmanın aktif üyesine, en fazla dakikada bir bağlantı
        if ($user && $user->activeMembershipIn($organization) && ! $broker->getRepository()->recentlyCreatedToken($user)) {
            $token = $broker->createToken($user);

            Mail::to($user->email)->send(new PasswordResetMail(
                organizationName: $organization->name,
                userName: $user->name,
                url: $organization->url('/sifre-sifirla/'.$token.'?email='.urlencode($user->email)),
                expiresInMinutes: (int) config('auth.passwords.users.expire', 60),
            ));

            $this->audit->tenant('auth.password_reset_requested', 'Şifre sıfırlama bağlantısı istendi', $user, [], $user);
        }

        return back()->with('status', self::SENT_MESSAGE);
    }

    public function edit(Request $request, string $token): View
    {
        return view('core.auth.reset-password', [
            'organization' => $this->current->getOrFail(),
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'min:10', 'max:200', 'confirmed'],
        ], [], ['email' => 'e-posta', 'password' => 'şifre']);
        $data['email'] = Str::lower($data['email']);

        $invalid = ValidationException::withMessages(['email' => 'Bağlantı geçersiz ya da süresi dolmuş. Yeni bir sıfırlama bağlantısı isteyin.']);

        // Yalnızca bu firmanın aktif üyesi, bu firmanın adresinden şifre sıfırlayabilir
        $user = User::where('email', $data['email'])->first();
        if (! $user || ! $user->activeMembershipIn($this->current->getOrFail())) {
            throw $invalid;
        }

        $status = Password::broker()->reset($data, function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw $invalid;
        }

        $this->audit->tenant('auth.password_reset', 'Şifresini sıfırladı', $user, [], $user);

        return redirect()->route('login')->with('status', 'Şifreniz değiştirildi. Yeni şifrenizle giriş yapabilirsiniz.');
    }
}
