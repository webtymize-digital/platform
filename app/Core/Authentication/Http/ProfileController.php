<?php

namespace App\Core\Authentication\Http;

use App\Core\Audit\AuditLogger;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Profil ve hesap ayarları: /profil
 * Hesap tektir (tüm firmalarda aynı kişi): ad ve şifre değişikliği her firmada geçerli olur.
 * E-posta, kimliği belirlediği için buradan değiştirilmez.
 */
class ProfileController
{
    public function __construct(private CurrentOrganization $current, private AuditLogger $audit) {}

    public function edit(Request $request): View
    {
        return view('core.profile.edit', [
            'user' => $request->user('web'),
            'membership' => $this->current->membership(),
        ]);
    }

    public function updateName(Request $request): RedirectResponse
    {
        $user = $request->user('web');
        $name = trim($request->validate(['name' => ['required', 'string', 'max:120']], [], ['name' => 'ad soyad'])['name']);

        if ($name !== $user->name) {
            $old = $user->name;
            $user->update(['name' => $name]);
            $this->audit->tenant('profile.updated', 'Adını değiştirdi: '.$old.' → '.$name, $user);
        }

        return back()->with('status', 'Bilgileriniz kaydedildi.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $user = $request->user('web');
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:200'],
            'password' => ['required', 'string', 'min:10', 'max:200', 'confirmed', 'different:current_password'],
        ], [
            'password.different' => 'Yeni şifre mevcut şifreyle aynı olamaz.',
        ], ['current_password' => 'mevcut şifre', 'password' => 'yeni şifre']);

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Mevcut şifre hatalı.']);
        }

        $user->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();
        $request->session()->regenerate();
        $this->audit->tenant('profile.password_changed', 'Şifresini değiştirdi', $user);

        return back()->with('status', 'Şifreniz değiştirildi.');
    }
}
