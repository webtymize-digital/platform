@extends('hrm::layout')

@section('title', 'Performans Raporları')

@section('hrm')
    <div class="head"><h1>Performans Raporları</h1></div>
    @include('hrm::performans.tabs')

    @if (! $cycle)
        <div class="card"><p class="muted" style="margin: 0;">Henüz değerlendirme dönemi yok. Sonuçlar ve raporlar, bir dönem aktifleştirilip değerlendirmeler tamamlandıktan sonra burada görünür.@if ($manage) <a href="{{ route('hrm.performans.cycles') }}">Dönemler</a> sekmesinden yeni bir dönem oluşturabilirsiniz.@endif </p></div>
    @else
    <div class="card">
        <form method="GET" action="{{ route('hrm.performans.report') }}" style="display: flex; gap: 10px; align-items: end; margin: 0;">
            <label>Dönem<br><select name="donem" onchange="this.form.submit()">@foreach ($cycles as $c)<option value="{{ $c->id }}" @selected($cycle->id === $c->id)>{{ $c->name }} ({{ \Modules\Hrm\Models\HrmReviewCycle::STATUS_LABELS[$c->status] }})</option>@endforeach</select></label>
            @if ($canExport)<a href="{{ route('hrm.performans.report.export', ['donem' => $cycle->id]) }}" class="btn ghost" style="margin-left: auto;">CSV İndir</a>@endif
        </form>
    </div>

    @if ($manage || $byDepartment->count() > 1)
        <div class="card" style="padding: 8px 22px;">
            <h2 style="margin-top: 14px;">Departman Bazlı</h2>
            <table>
                <thead><tr><th>Departman</th><th>Kişi</th><th>Puanlanan</th><th>Ortalama puan</th></tr></thead>
                <tbody>@foreach ($byDepartment as $d)<tr><td>{{ $d['name'] }}</td><td>{{ $d['people'] }}</td><td>{{ $d['scored'] }}</td><td>{{ $d['avg'] ?? '—' }}</td></tr>@endforeach</tbody>
            </table>
        </div>
    @endif

    <div class="card" style="padding: 8px 22px;">
        <h2 style="margin-top: 14px;">Personel Sonuçları</h2>
        <table>
            <thead><tr><th>Personel</th><th>Öz</th><th>Yönetici</th><th>Genel</th><th></th></tr></thead>
            <tbody>
                @foreach ($employees as $e)
                    @php($r = $results[$e->id])
                    <tr>
                        <td>{{ $e->fullName() }}<br><span class="muted" style="font-size: 12px;">{{ $e->department?->name }}</span></td>
                        <td>{{ $r['types']['self']['mean'] ?? '—' }}</td>
                        <td>{{ $r['types']['manager']['mean'] ?? '—' }}</td>
                        <td><strong>{{ $r['overall'] ?? '—' }}</strong></td>
                        <td><a href="{{ route('hrm.performans.result', ['cycleId' => $cycle->id, 'employeeId' => $e->id]) }}" class="btn small ghost">Ayrıntı</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
 @endif
@endsection
