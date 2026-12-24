<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmApiKey;
use Modules\Hrm\Support\HrmSettings;

/** Modül 15: API anahtarı yönetimi. Anahtar yalnızca oluşturulurken bir kez gösterilir. */
class ApiKeyController
{
    use AuthorizesHrm;

    private const MAX_ACTIVE = 20;

    public function __construct(private HrmSettings $settings, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $this->gate($request);

        return view('hrm::entegrasyon.api', [
            'keys' => HrmApiKey::orderByDesc('id')->limit(100)->get(),
            'baseUrl' => 'https://'.$request->getHost().'/api/hrm/v1',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->gate($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => [Rule::in(array_keys(HrmApiKey::SCOPES))],
            'include_contact' => ['nullable', 'boolean'],
            'ttl_days' => ['required', Rule::in(['30', '90', '365', '0'])],
        ], [
            'name.required' => 'Anahtara bir ad verin.', 'scopes.required' => 'En az bir veri alanı seçin.', 'scopes.min' => 'En az bir veri alanı seçin.', 'ttl_days.required' => 'Geçerlilik süresi seçin.',
        ]);

        $active = HrmApiKey::whereNull('revoked_at')->count();
        if ($active >= self::MAX_ACTIVE) {
            return back()->withErrors(['name' => 'En fazla '.self::MAX_ACTIVE.' etkin anahtar olabilir. Kullanılmayanları iptal edin.'])->withInput();
        }

        $token = 'whrm_'.Str::random(40);
        $key = HrmApiKey::create([
            'name' => $data['name'], 'prefix' => substr($token, 0, 10), 'key_hash' => HrmApiKey::hash($token),
            'scopes' => array_values($data['scopes']), 'include_contact' => (bool) ($data['include_contact'] ?? false),
            'expires_at' => (int) $data['ttl_days'] > 0 ? now()->addDays((int) $data['ttl_days']) : null,
            'created_by_user_id' => $request->user('web')->id,
        ]);

        $this->audit->tenant('hrm.employee_changed', "API anahtarı oluşturuldu: “{$key->name}”.", null, ['tur' => 'api_anahtari_olusturma', 'kapsam' => $key->scopes, 'iletisim' => $key->include_contact]);

        return redirect()->route('hrm.entegrasyon.api')->with('new_token', $token)->with('status', 'API anahtarı oluşturuldu. Anahtarı şimdi kopyalayın; bir daha gösterilmez.');
    }

    public function revoke(Request $request, int $id): RedirectResponse
    {
        $this->gate($request);
        $key = HrmApiKey::findOrFail($id);

        if ($key->revoked_at === null) {
            $key->update(['revoked_at' => now()]);
            $this->audit->tenant('hrm.employee_changed', "API anahtarı iptal edildi: “{$key->name}”.", null, ['tur' => 'api_anahtari_iptal']);
        }

        return redirect()->route('hrm.entegrasyon.api')->with('status', 'API anahtarı iptal edildi.');
    }

    private function gate(Request $request): void
    {
        $this->allow($request, 'entegrasyon.update');
        abort_unless($this->settings->featureEnabled('entegrasyon', 'api'), 404);
    }
}
