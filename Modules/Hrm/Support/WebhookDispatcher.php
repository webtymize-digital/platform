<?php

namespace Modules\Hrm\Support;

use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Support\Str;
use Modules\Hrm\Jobs\DeliverWebhook;
use Modules\Hrm\Models\HrmEmployee;
use Modules\Hrm\Models\HrmLeaveRequest;
use Modules\Hrm\Models\HrmWebhook;
use Modules\Hrm\Models\HrmWebhookDelivery;

/** Olayı abone webhook'lara teslim kaydı olarak yazar ve kuyruğa atar. Yük, kişisel veri taşımaz: kimlik, ad ve durum bilgileri vardır. */
class WebhookDispatcher
{
    public function __construct(private CurrentOrganization $current, private HrmSettings $settings) {}

    /** Eski çağrılarla uyum için; abone listesi önbelleğe alınmaz. */
    public function forget(): void {}

    public function dispatch(string $event, array $data): void
    {
        if ($this->current->id() === null || ! $this->settings->featureEnabled('entegrasyon', 'api')) {
            return;
        }

        foreach (HrmWebhook::where('is_active', true)->get() as $webhook) {
            if (in_array($event, (array) $webhook->events, true)) {
                $this->enqueue($webhook, $event, $data);
            }
        }
    }

    /** Bağlantıyı denemek için tek bir webhook'a örnek olay gönderir. */
    public function ping(HrmWebhook $webhook): HrmWebhookDelivery
    {
        return $this->enqueue($webhook, 'test.ping', ['mesaj' => 'Webtymize İK webhook bağlantı testi']);
    }

    private function enqueue(HrmWebhook $webhook, string $event, array $data): HrmWebhookDelivery
    {
        $delivery = HrmWebhookDelivery::create([
            'webhook_id' => $webhook->id, 'event' => $event, 'status' => 'pending',
            'payload' => ['id' => (string) Str::uuid(), 'event' => $event, 'created_at' => now()->toIso8601String(), 'data' => $data],
        ]);

        DeliverWebhook::dispatch($delivery->id);

        return $delivery;
    }

    public static function employeeData(HrmEmployee $e): array
    {
        return ['id' => $e->id, 'personel_no' => $e->employee_number, 'ad' => $e->first_name, 'soyad' => $e->last_name,
            'durum' => $e->status === HrmEmployee::STATUS_ACTIVE ? 'aktif' : 'ayrildi', 'departman_id' => $e->department_id];
    }

    public static function leaveData(HrmLeaveRequest $l): array
    {
        return ['id' => $l->id, 'personel_id' => $l->employee_id, 'izin_turu_id' => $l->leave_type_id, 'baslangic' => $l->start_date?->toDateString(),
            'bitis' => $l->end_date?->toDateString(), 'gun' => (float) $l->days, 'durum' => $l->status];
    }
}
