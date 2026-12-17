@extends('core.app')

@section('title', 'Abonelik · '.$organization->name)

@section('content')
    <div class="head"><h1>Abonelik ve paket</h1></div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 18px;">
        <div class="card" style="margin: 0;">
            <div class="muted" style="font-size: 13px;">Kullanıcı kapasitesi</div>
            <div style="font-size: 26px; font-weight: 700; color: var(--primary); margin-top: 6px;">{{ $usedSeats }} / {{ $organization->user_capacity }}</div>
            <div class="muted" style="font-size: 13px;">en az bir ürüne erişimi olan kullanıcı</div>
        </div>
        <div class="card" style="margin: 0;">
            <div class="muted" style="font-size: 13px;">Paket</div>
            <div style="font-size: 20px; font-weight: 700; color: var(--primary); margin-top: 6px;">{{ $subscription?->tier?->label() ?? 'Özel' }}</div>
            <div class="muted" style="font-size: 13px;">{{ \App\Core\Subscriptions\Models\Subscription::PERIOD_LABELS[$subscription?->billing_period] ?? 'Dönem belirtilmedi' }}</div>
        </div>
        @if ($estimate !== null)
            <div class="card" style="margin: 0;">
                <div class="muted" style="font-size: 13px;">Dönem tutarı</div>
                <div style="font-size: 20px; font-weight: 700; color: var(--primary); margin-top: 6px;">{{ \App\Core\Subscriptions\Models\CapacityTier::formatPrice($estimate) }}</div>
                <div class="muted" style="font-size: 13px;">{{ $activeCount }} aktif ürün · KDV hariç</div>
            </div>
        @endif
    </div>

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
        <p class="muted" style="margin: 0;">Kapasiteyi artırmak, ürün eklemek ya da süre uzatmak için Webtymize ile iletişime geçin: <a href="mailto:info@webtymize.com">info@webtymize.com</a>. Çevrim içi ödeme yakında bu sayfadan yapılabilecek.</p>
    </div>
@endsection
