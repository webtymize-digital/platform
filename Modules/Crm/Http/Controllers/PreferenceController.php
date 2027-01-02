<?php

namespace Modules\Crm\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Crm\Models\UserPreference;
use Modules\Crm\Support\CrmAccess;

/** Kullanıcının kendi CRM bildirim tercihleri ve (isteğe bağlı) kendi e-posta gönderim hesabı. */
class PreferenceController
{
    private const PORTS = [25, 465, 587, 2525];

    public function __construct(private CrmAccess $access) {}

    public function edit(): View
    {
        return view('crm::preferences', ['prefs' => UserPreference::forMembership((int) $this->access->membershipId()), 'canWrite' => $this->access->canWrite()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $prefs = $this->mine();
        $prefs->fill([
            'notify_task_assigned' => $request->boolean('notify_task_assigned'),
            'notify_task_reminder' => $request->boolean('notify_task_reminder'),
            'notify_task_overdue' => $request->boolean('notify_task_overdue'),
            'notify_record_assigned' => $request->boolean('notify_record_assigned'),
            'notify_record_change' => $request->boolean('notify_record_change'),
            'notify_mail' => $request->boolean('notify_mail'),
        ])->save();

        return back()->with('status', 'Tercihler kaydedildi.');
    }

    /** E-posta gönderim hesabı (SMTP). Şifre boş bırakılırsa mevcut şifre korunur. */
    public function smtp(Request $request): RedirectResponse
    {
        abort_unless($this->access->canWrite(), 403);
        $v = $request->validate([
            'smtp_host' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'smtp_port' => ['required', 'integer', 'in:'.implode(',', self::PORTS)],
            'smtp_encryption' => ['required', 'in:tls,ssl,none'],
            'smtp_username' => ['required', 'string', 'max:200'],
            'smtp_password' => ['nullable', 'string', 'max:200'],
            'smtp_from' => ['nullable', 'email', 'max:200'],
        ]);
        $host = strtolower($v['smtp_host']);
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
        // İç ağ adreslerine bağlanılamaz (güvenlik): yalnızca genel internet SMTP sunucuları
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw ValidationException::withMessages(['smtp_host' => 'Bu sunucu adresi kullanılamaz. Herkese açık bir SMTP sunucusu girin.']);
        }

        $prefs = $this->mine();
        if (($v['smtp_password'] ?? '') === '' && ! $prefs->hasSmtp()) {
            throw ValidationException::withMessages(['smtp_password' => 'Şifre gerekli.']);
        }
        $prefs->fill([
            'smtp_host' => $host, 'smtp_port' => (int) $v['smtp_port'], 'smtp_encryption' => $v['smtp_encryption'] === 'none' ? null : $v['smtp_encryption'],
            'smtp_username' => $v['smtp_username'], 'smtp_from' => $v['smtp_from'] ?? null,
        ]);
        if (($v['smtp_password'] ?? '') !== '') {
            $prefs->smtp_password = $v['smtp_password'];
        }
        $prefs->save();

        return back()->with('status', 'E-posta hesabı kaydedildi. Bundan sonra e-postalar bu hesapla gönderilir.');
    }

    public function smtpRemove(): RedirectResponse
    {
        $prefs = $this->mine();
        $prefs->forceFill(['smtp_host' => null, 'smtp_port' => null, 'smtp_encryption' => null, 'smtp_username' => null, 'smtp_password' => null, 'smtp_from' => null])->save();

        return back()->with('status', 'E-posta hesabı kaldırıldı. E-postalar platformun ortak hesabıyla gönderilir.');
    }

    private function mine(): UserPreference
    {
        return UserPreference::forMembership((int) $this->access->membershipId());
    }
}
