<?php

namespace Modules\Hrm\Http\Middleware;

use App\Core\Tenancy\CurrentOrganization;
use Closure;
use Illuminate\Http\Request;
use Modules\Hrm\Models\HrmApiKey;
use Modules\Hrm\Support\HrmSettings;
use Symfony\Component\HttpFoundation\Response;

/** API isteğinde "Authorization: Bearer <anahtar>" doğrular. Anahtar yalnızca kendi firmasının alt alan adında geçerlidir. */
class HrmApiAuth
{
    public function __construct(private HrmSettings $settings, private CurrentOrganization $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');
        $this->settings->forget();   // web isteklerindeki HrmBootstrap'ın yaptığı sıfırlama

        $token = (string) $request->bearerToken();
        $key = $token !== '' && strlen($token) <= 200 ? HrmApiKey::where('key_hash', HrmApiKey::hash($token))->first() : null;

        if (! $key || ! $key->isActive()) {
            return response()->json(['hata' => 'Geçersiz, süresi dolmuş ya da iptal edilmiş API anahtarı.'], 401, ['WWW-Authenticate' => 'Bearer']);
        }

        // Entegrasyon modülü ya da API özelliği kapalıysa API yok sayılır
        if (! $this->settings->featureEnabled('entegrasyon', 'api')) {
            return response()->json(['hata' => 'API bu firmada kapalı.'], 403);
        }

        $key->forceFill(['request_count' => $key->request_count + 1]);
        if ($key->last_used_at === null || $key->last_used_at->lt(now()->subMinute())) {
            $key->last_used_at = now();
        }
        $key->save();

        $request->attributes->set('hrm_api_key', $key);

        return $next($request);
    }
}
