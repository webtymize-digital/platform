@extends('hrm::layout')

@section('title', 'Webhook’lar')

@section('hrm')
    <div class="head"><h1>Webhook’lar</h1></div>
    @include('hrm::entegrasyon.tabs')

    @if (session('new_secret'))
        <div class="card" style="border: 2px solid #1a7f4b;">
            <h2 style="margin-top: 0;">İmza anahtarınız</h2>
            <p class="muted">Bu anahtar yalnızca şimdi gösterilir. Gelen isteklerin bizden geldiğini doğrulamak için alıcı sistemde saklayın.</p>
            <input type="text" readonly value="{{ session('new_secret') }}" onclick="this.select()" style="width: 100%; font-family: monospace; padding: 10px;">
        </div>
    @endif

    <div class="card">
        <h2 style="margin-top: 0;">Yeni webhook</h2>
        <form method="POST" action="{{ route('hrm.entegrasyon.webhooks.store') }}">
            @csrf
            <div style="display: flex; gap: 14px; flex-wrap: wrap;">
                <label>Ad<br><input type="text" name="name" value="{{ old('name') }}" maxlength="120" required></label>
                <label style="flex: 1; min-width: 280px;">Adres (https)<br><input type="url" name="url" value="{{ old('url') }}" maxlength="500" placeholder="https://ornek.com/webhook" style="width: 100%;" required></label>
            </div>
            <p style="margin-bottom: 4px;">Bildirilecek olaylar:</p>
            <div style="display: flex; gap: 16px; flex-wrap: wrap;">
                @foreach (\Modules\Hrm\Models\HrmWebhook::EVENTS as $key => $label)
                    <label><input type="checkbox" name="events[]" value="{{ $key }}" @checked(is_array(old('events')) && in_array($key, old('events'), true))> {{ $label }}</label>
                @endforeach
            </div>
            <p class="muted" style="font-size: 13px;">Olay yükünde kimlik, ad ve durum bilgisi bulunur; kimlik numarası, ücret ve izin nedeni gönderilmez. Her istek <code>X-Webtymize-Signature</code> başlığıyla HMAC-SHA256 imzalıdır (imzalanan metin: <code>zaman.damgası + "." + gövde</code>, zaman damgası <code>X-Webtymize-Timestamp</code> başlığındadır). Başarısız teslimler 5 kez denenir.</p>
            <button type="submit" class="btn">Webhook Oluştur</button>
        </form>
    </div>

    <div class="card" style="padding: 8px 22px;">
        <h2 style="margin-top: 14px;">Tanımlı webhook’lar</h2>
        @if ($webhooks->isEmpty())
            <p class="muted">Henüz webhook yok.</p>
        @else
            <table>
                <thead><tr><th>Ad</th><th>Adres</th><th>Olaylar</th><th>Durum</th><th></th></tr></thead>
                <tbody>
                    @foreach ($webhooks as $w)
                        <tr>
                            <td>{{ $w->name }}</td>
                            <td class="muted" style="word-break: break-all;">{{ $w->url }}</td>
                            <td class="muted">{{ collect($w->events)->map(fn ($e) => \Modules\Hrm\Models\HrmWebhook::EVENTS[$e] ?? $e)->implode(', ') }}</td>
                            <td><span class="pill">{{ $w->is_active ? 'Etkin' : 'Durduruldu' }}</span>@if ($w->disabled_reason)<div class="muted" style="font-size: 12px;">{{ $w->disabled_reason }}</div>@endif</td>
                            <td style="white-space: nowrap;">
                                <form method="POST" action="{{ route('hrm.entegrasyon.webhooks.test', ['id' => $w->id]) }}" class="inline">@csrf<button type="submit" class="btn small ghost">Test Gönder</button></form>
                                <form method="POST" action="{{ route('hrm.entegrasyon.webhooks.toggle', ['id' => $w->id]) }}" class="inline">@csrf @method('PUT')<button type="submit" class="btn small ghost">{{ $w->is_active ? 'Durdur' : 'Etkinleştir' }}</button></form>
                                <form method="POST" action="{{ route('hrm.entegrasyon.webhooks.destroy', ['id' => $w->id]) }}" class="inline" onsubmit="return confirm('Webhook ve teslim kayıtları silinsin mi?');">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="card" style="padding: 8px 22px;">
        <h2 style="margin-top: 14px;">Son teslimler</h2>
        @if ($deliveries->isEmpty())
            <p class="muted">Henüz teslim yok.</p>
        @else
            <table>
                <thead><tr><th>Zaman</th><th>Webhook</th><th>Olay</th><th>Durum</th><th>Deneme</th><th>Yanıt</th></tr></thead>
                <tbody>
                    @foreach ($deliveries as $d)
                        <tr>
                            <td class="muted">{{ $d->created_at->format('d.m.Y H:i') }}</td>
                            <td>{{ $d->webhook?->name }}</td>
                            <td><code>{{ $d->event }}</code></td>
                            <td><span class="pill">{{ \Modules\Hrm\Models\HrmWebhookDelivery::STATUS_LABELS[$d->status] ?? $d->status }}</span></td>
                            <td>{{ $d->attempts }}</td>
                            <td class="muted">{{ $d->response_code ?? '—' }}@if ($d->error) · {{ $d->error }}@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
