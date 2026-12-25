@extends('hrm::layout')

@section('title', 'Performans Raporu')

@section('hrm')
    <div class="head"><h1>Performans Raporu</h1></div>
    @include('hrm::performans.tabs')

    @if (! $cycle)
        <div class="card"><p class="muted" style="margin: 0;">Henüz değerlendirme dönemi yok. Sonuçlar ve raporlar, bir dönem açılıp değerlendirmeler tamamlandıktan sonra burada görünür.@if ($manage) <a href="{{ route('hrm.performans.cycles') }}">Dönemler</a> sekmesinden yeni bir dönem oluşturabilirsiniz.@endif </p></div>
    @else
    <div class="card">
        <form method="GET" action="{{ route('hrm.performans.report') }}" style="display: flex; gap: 10px; align-items: end; margin: 0;">
            <label>Dönem<br><select name="donem" onchange="this.form.submit()">@foreach ($cycles as $c)<option value="{{ $c->id }}" @selected($cycle->id === $c->id)>{{ $c->name }} ({{ \Modules\Hrm\Models\HrmReviewCycle::STATUS_LABELS[$c->status] }})</option>@endforeach</select></label>
            @if ($canExport)<a href="{{ route('hrm.performans.report.export', ['donem' => $cycle->id]) }}" class="btn ghost">CSV indir</a>@endif
        </form>
    </div>

    @if ($manage || $byDepartment->count() > 1)
        <div class="card" style="padding: 8px 22px;">
            <h2 style="margin-top: 14px;">Departman Bazlı</h2>
            <table>
                <thead><tr><th>Departman</th><th>Kişi</th><th>Puanlanan</th><th>Ortalama puan</th><th>Hedef gerçekleşme</th></tr></thead>
                <tbody>@foreach ($byDepartment as $d)<tr><td>{{ $d['name'] }}</td><td>{{ $d['people'] }}</td><td>{{ $d['scored'] }}</td><td>{{ $d['avg'] ?? '—' }}</td><td>{{ $d['goal'] !== null ? '%'.$d['goal'] : '—' }}</td></tr>@endforeach</tbody>
            </table>
        </div>
    @endif

    <div class="card" style="padding: 8px 22px;">
        <h2 style="margin-top: 14px;">Personel Sonuçları</h2>
        <table>
            <thead><tr><th>Personel</th><th>Öz</th><th>Yönetici</th><th>Ekip arkadaşı</th><th>Ast</th><th>Genel</th><th>Hedef</th><th></th></tr></thead>
            <tbody>
                @foreach ($employees as $e)
                    @php($r = $results[$e->id])
                    <tr>
                        <td>{{ $e->fullName() }}<br><span class="muted" style="font-size: 12px;">{{ $e->department?->name }}</span></td>
                        <td>{{ $r['types']['self']['mean'] ?? '—' }}</td>
                        <td>{{ $r['types']['manager']['mean'] ?? '—' }}</td>
                        <td>{{ ($manage || $r['types']['peer']['count'] >= \Modules\Hrm\Support\ReviewResults::MIN_ANONYMOUS) ? ($r['types']['peer']['mean'] ?? '—') : '—' }}</td>
                        <td>{{ ($manage || $r['types']['subordinate']['count'] >= \Modules\Hrm\Support\ReviewResults::MIN_ANONYMOUS) ? ($r['types']['subordinate']['mean'] ?? '—') : '—' }}</td>
                        <td><strong>{{ $r['overall'] ?? '—' }}</strong></td>
                        <td>{{ isset($goalRates[$e->id]) ? '%'.$goalRates[$e->id] : '—' }}</td>
                        <td><a href="{{ route('hrm.performans.result', ['cycleId' => $cycle->id, 'employeeId' => $e->id]) }}" class="btn small ghost">Ayrıntı</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="muted" style="font-size: 13px;">Genel puan; yönetici, ekip arkadaşı ve ast ortalamalarının ortalamasıdır (öz değerlendirme hariç). Ekip arkadaşı ve ast sonuçları en az 2 yanıt olunca gösterilir.</p>
    </div>
 @endif
@endsection
