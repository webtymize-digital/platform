<?php

namespace App\Core\Authentication\Http;

use App\Core\Tenancy\CurrentOrganization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Firma adresinde giriş: yalnızca o firmada aktif üyeliği olan kullanıcı girebilir. */
class LoginController
{
    public const SESSION_KEY = 'organization_id';

    public function __construct(private CurrentOrganization $current) {}

    public function show(): View|RedirectResponse
    {
        if (Auth::guard('web')->check()) {
            return redirect()->route('workspace.home');
        }

        return view('core.auth.login', ['organization' => $this->current->getOrFail()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:200'],
        ], [], ['email' => 'e-posta', 'password' => 'şifre']);

        $organization = $this->current->getOrFail();
        $key = 'login|'.$organization->getKey().'|'.Str::lower($data['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => 'Çok fazla deneme yapıldı. Lütfen '.RateLimiter::availableIn($key).' saniye sonra tekrar deneyin.',
            ]);
        }

        $user = User::query()->where('email', Str::lower($data['email']))->first();
        $valid = $user && Hash::check($data['password'], $user->password) && $user->activeMembershipIn($organization);

        if (! $valid) {
            RateLimiter::hit($key, 60);
            // Hesap var mı yok mu, bu firmada mı değil mi: hiçbirini belli etmeyen tek mesaj
            throw ValidationException::withMessages(['email' => 'E-posta adresi veya şifre hatalı.']);
        }

        RateLimiter::clear($key);
        Auth::guard('web')->login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, $organization->getKey());

        return redirect()->intended(route('workspace.home'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
