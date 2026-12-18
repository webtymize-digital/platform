@extends('core.app')

@section('title', 'Abonelik · '.$organization->name)

@php($fmt = fn ($v) => \App\Core\Subscriptions\Pricing::format($v))
@php($storagePct = $storageLimit > 0 ? min(100, (int) round($usedStorage / $storageLimit * 100)) : 0)

@section('content')
    <div class="head"><h1>Abonelik ve paket</h1></div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 18px;">
        <div class="card" style="margin: 0;">
            <div class="muted" style="font-size: 13px;">Paket</div>
            <div style="font-size: 22px; font-weight: 700; color: var(--primary); margin-top: 6px;">{{ $subscription?->plan?->name ?? 'Özel' }}</div>
            <div class="muted" style="font-size: 13px;">{{ \App\Core\Subscriptions\Models\Subscription::PERIOD_LABELS[$subscription?->billing_period] ?? 'Dönem belirtilmedi' }}</div>
        </div>
        <div class="card" style="margin: 0;">
            <div class="muted" style="font-size: 13px;">Kullanıcı</div>
            <div style="font-size: 22px; font-weight: 700; color: var(--primary); margin-top: 6px;">{{ $usedSeats }} / {{ $organization->user_capacity }}</div>
            <div class="muted" style="font-size: 13px;">tüm ürünlerde ortak</div>
        </div>
        <div class="card" style="margin: 0;">
            <div class="muted" style="font-size: 13px;">Depolama</div>
            <div style="font-size: 22px; font-weight: 700; color: var(--primary); margin-top: 6px;">
                {{ \App\Core\Subscriptions\Models\Plan::formatStorage((int) ceil($usedStorage / 1048576)) }} / {{ \App\Core\Subscriptions\Models\Plan::formatStorage($organization->storage_mb) }}
            </div>
            <div style="height: 6px; background: var(--line); border-radius: 999px; margin-top: 8px; overflow: hidden;">
                <div style="height: 100%; width: {{ $storagePct }}%; background: {{ $storagePct >= 90 ? 'var(--danger)' : 'var(--accent)' }};"></div>
            </div>
        </div>
    </div>

    @if ($quote)
        <div class="card">
            <h2>Dönem tutarı ({{ $quote['period'] === 'yearly' ? 'yıllık' : 'aylık' }})</h2>
            @if ($quote['complete'])
                <table>
                    <tbody>
                        @foreach ($quote['items'] as $item)
                            <tr><td>{{ $item['name'] }}</td><td style="text-align: right;">{{ $fmt($item['price']) }}</td></tr>
                        @endforeach
                        @if ($quote['discount'] > 0)
                            <tr><td style="color: var(--ok);">Birlikte alım indirimi</td><td style="text-align: right; color: var(--ok);">−{{ $fmt($quote['discount']) }}</td></tr>
                        @endif
                        <tr><td><strong>Toplam (KDV dahil)</strong></td><td style="text-align: right;"><strong>{{ $fmt($quote['total']) }}</strong></td></tr>
                        <tr><td class="muted" style="font-size: 13px;">İçindeki KDV (%20)</td><td class="muted" style="text-align: right; font-size: 13px;">{{ $fmt($quote['vat']) }}</td></tr>
                    </tbody>
                </table>
            @else
                <p class="muted" style="margin: 0;">Tutar bilgisi için Webtymize ile iletişime geçin.</p>
            @endif
        </div>
    @endif

    <div class="card" style="padding: 8px 22px;">
        <table>
            <thead><tr><th>Ürün</th><th>Durum</th><th>Başlangıç</th><th>Bitiş</th></tr></thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td><strong>{{ $row['name'] }}</strong></td>
                        <td>@if ($row['status'][1])<span class="pill {{ $row['status'][1] }}">{{ $row['status'][0] }}</span>@else<span class="muted">{{ $row['status'][0] }}</span>@endif</td>
                        <td class="muted">{{ $row['item']?->starts_at?->format('d.m.Y') ?? '—' }}</td>
                        <td class="muted">{{ $row['item'] ? ($row['item']->ends_at?->format('d.m.Y') ?? 'Süresiz') : '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="card">
        <h2>Değişiklik talebi</h2>
        <p class="muted" style="margin: 0;">Paket yükseltmek, ürün eklemek ya da süre uzatmak için Webtymize ile iletişime geçin: <a href="mailto:info@webtymize.com">info@webtymize.com</a>. Fatura bilgilerinizi <a href="{{ route('billing.edit') }}">Ödeme ve fatura</a> sayfasından girebilirsiniz; çevrim içi ödeme yakında bu sayfalardan yapılabilecek.</p>
    </div>
@endsection
