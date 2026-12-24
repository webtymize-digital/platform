<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmWebhook;
use Modules\Hrm\Models\HrmWebhookDelivery;
use Modules\Hrm\Support\HrmSettings;
use Modules\Hrm\Support\WebhookDispatcher;
use Modules\Hrm\Support\WebhookUrl;

/** Modül 15: webhook yönetimi. İmza anahtarı yalnızca oluşturulurken bir kez gösterilir. */
class WebhookController
{
    use AuthorizesHrm;

    private const MAX = 10;

    public function __construct(private HrmSettings $settings, private AuditLogger $audit, private WebhookDispatcher $dispatcher) {}

    public function index(Request $request): View
    {
        $this->gate($request);

        return view('hrm::entegrasyon.webhooks', [
            'webhooks' => HrmWebhook::orderByDesc('id')->get(),
            'deliveries' => HrmWebhookDelivery::with('webhook:id,name')->orderByDesc('id')->limit(25)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->gate($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'url' => ['required', 'string', 'max:500'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => [Rule::in(array_keys(HrmWebhook::EVENTS))],
        ], ['name.required' => 'Webhook’a bir ad verin.', 'url.required' => 'Adres girin.', 'events.required' => 'En az bir olay seçin.', 'events.min' => 'En az bir olay seçin.']);

        if (($error = WebhookUrl::validate($data['url'])) !== null) {
            return back()->withErrors(['url' => $error])->withInput();
        }
        if (HrmWebhook::count() >= self::MAX) {
            return back()->withErrors(['name' => 'En fazla '.self::MAX.' webhook tanımlanabilir.'])->withInput();
        }

        $secret = 'whsec_'.Str::random(32);
        $webhook = HrmWebhook::create([
            'name' => $data['name'], 'url' => $data['url'], 'secret' => $secret, 'events' => array_values($data['events']),
            'created_by_user_id' => $request->user('web')->id,
        ]);
        $this->dispatcher->forget();

        $this->audit->tenant('hrm.employee_changed', "Webhook oluşturuldu: “{$webhook->name}”.", null, ['tur' => 'webhook_olusturma', 'olaylar' => $webhook->events]);

        return redirect()->route('hrm.entegrasyon.webhooks')->with('new_secret', $secret)->with('status', 'Webhook oluşturuldu. İmza anahtarını şimdi kopyalayın; bir daha gösterilmez.');
    }

    public function toggle(Request $request, int $id): RedirectResponse
    {
        $this->gate($request);
        $webhook = HrmWebhook::findOrFail($id);

        $webhook->update($webhook->is_active
            ? ['is_active' => false, 'disabled_reason' => 'Elle durduruldu.']
            : ['is_active' => true, 'failure_streak' => 0, 'disabled_reason' => null]);
        $this->dispatcher->forget();

        return redirect()->route('hrm.entegrasyon.webhooks')->with('status', $webhook->is_active ? 'Webhook etkinleştirildi.' : 'Webhook durduruldu.');
    }

    public function test(Request $request, int $id): RedirectResponse
    {
        $this->gate($request);
        $this->dispatcher->ping(HrmWebhook::findOrFail($id));

        return redirect()->route('hrm.entegrasyon.webhooks')->with('status', 'Test olayı gönderildi. Sonucu aşağıdaki teslim kayıtlarında görürsünüz.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->gate($request);
        $webhook = HrmWebhook::findOrFail($id);
        $name = $webhook->name;
        $webhook->delete();
        $this->dispatcher->forget();

        $this->audit->tenant('hrm.employee_changed', "Webhook silindi: “{$name}”.", null, ['tur' => 'webhook_silme']);

        return redirect()->route('hrm.entegrasyon.webhooks')->with('status', 'Webhook silindi.');
    }

    private function gate(Request $request): void
    {
        $this->allow($request, 'entegrasyon.update');
        abort_unless($this->settings->featureEnabled('entegrasyon', 'api'), 404);
    }
}
