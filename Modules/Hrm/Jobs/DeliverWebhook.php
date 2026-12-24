<?php

namespace Modules\Hrm\Jobs;

use App\Core\Tenancy\Jobs\OrganizationJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Modules\Hrm\Models\HrmWebhook;
use Modules\Hrm\Models\HrmWebhookDelivery;
use Modules\Hrm\Support\WebhookUrl;
use Throwable;

/**
 * Tek bir webhook teslimini dener. Başarısızlıkta artan aralıklarla (1, 5, 15, 60 dk) en çok 5 kez yeniden dener.
 * Hata, istek açan kullanıcıya yansımaz: sonuç teslim kaydına yazılır.
 */
class DeliverWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, OrganizationJob, Queueable;

    public int $tries = 1;

    private const BACKOFF = [60, 300, 900, 3600];

    public function __construct(public int $deliveryId)
    {
        $this->captureOrganization();
    }

    public function handle(): void
    {
        $delivery = HrmWebhookDelivery::find($this->deliveryId);
        $webhook = $delivery ? HrmWebhook::find($delivery->webhook_id) : null;

        if (! $delivery || ! $webhook || $delivery->status !== 'pending') {
            return;
        }

        if (! $webhook->is_active && $delivery->event !== 'test.ping') {
            $delivery->update(['status' => 'failed', 'error' => 'Webhook devre dışı.']);

            return;
        }

        $attempt = $delivery->attempts + 1;
        [$ok, $code, $error] = $this->send($webhook, $delivery);

        if ($ok) {
            $delivery->update(['status' => 'success', 'attempts' => $attempt, 'response_code' => $code, 'error' => null, 'delivered_at' => now()]);
            $webhook->update(['failure_streak' => 0]);

            return;
        }

        $final = $attempt >= HrmWebhookDelivery::MAX_ATTEMPTS;
        $delivery->update(['status' => $final ? 'failed' : 'pending', 'attempts' => $attempt, 'response_code' => $code, 'error' => mb_substr((string) $error, 0, 190)]);

        if ($final) {
            $streak = $webhook->failure_streak + 1;
            $webhook->update($streak >= HrmWebhook::MAX_FAILURES
                ? ['failure_streak' => $streak, 'is_active' => false, 'disabled_reason' => 'Art arda çok sayıda başarısız teslim nedeniyle durduruldu.']
                : ['failure_streak' => $streak]);
        } elseif ($this->job) {
            $this->release(self::BACKOFF[min($attempt - 1, count(self::BACKOFF) - 1)]);
        }
    }

    /** @return array{0: bool, 1: int|null, 2: string|null} */
    private function send(HrmWebhook $webhook, HrmWebhookDelivery $delivery): array
    {
        if (WebhookUrl::validate($webhook->url) !== null || ($ip = WebhookUrl::resolvePublic($webhook->url)) === null) {
            return [false, null, 'Adres çözümlenemedi ya da genel internet dışında.'];
        }

        $body = json_encode($delivery->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $timestamp = (string) now()->timestamp;
        $host = (string) parse_url($webhook->url, PHP_URL_HOST);

        try {
            $response = Http::withBody($body, 'application/json')
                ->withHeaders([
                    'User-Agent' => 'Webtymize-HRM-Webhook/1.0',
                    'X-Webtymize-Event' => $delivery->event,
                    'X-Webtymize-Delivery' => (string) ($delivery->payload['id'] ?? $delivery->id),
                    'X-Webtymize-Timestamp' => $timestamp,
                    'X-Webtymize-Signature' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $webhook->secret),
                ])
                ->timeout(10)->connectTimeout(5)
                ->withOptions(['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => ["{$host}:443:{$ip}"]]])
                ->send('POST', $webhook->url);
        } catch (Throwable $e) {
            return [false, null, 'Bağlantı kurulamadı veya zaman aşımı.'];
        }

        return $response->successful() ? [true, $response->status(), null] : [false, $response->status(), 'Alıcı '.$response->status().' koduyla yanıt verdi.'];
    }
}
