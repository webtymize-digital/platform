@extends('hrm::layout')

@section('title', 'İşe Alım Raporları')

@section('hrm')
    <div class="head"><h1>İşe Alım Raporları</h1></div>
    @include('hrm::ise_alim.tabs')

    <div class="card">
        <form method="GET" action="{{ route('hrm.ise_alim.reports') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0;">
            <label>Başlangıç<br><input type="date" name="baslangic" value="{{ $from->toDateString() }}" style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
            <label>Bitiş<br><input type="date" name="bitis" value="{{ $to->toDateString() }}" style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
            <button type="submit" class="btn">Göster</button>
            @if ($canExport)<a href="{{ route('hrm.ise_alim.reports.export', ['baslangic' => $from->toDateString(), 'bitis' => $to->toDateString()]) }}" class="btn ghost">CSV indir</a>@endif
        </form>
    </div>

    <div style="display: flex; gap: 12px; flex-wrap: wrap;">
        @foreach ([['Toplam başvuru', $total], ['Süreci devam eden', $open], ['İşe alınan', $hiredCount], ['Olumsuz', $rejectedCount], ['Ort. işe alım süresi', $avgDays === null ? '—' : $avgDays.' gün'], ['İşe alım oranı', $positiveRate === null ? '—' : '%'.$positiveRate], ['Olumlu / olumsuz görüşme', $interviewPositive.' / '.$interviewNegative]] as [$label, $value])
            <div class="card" style="min-width: 160px; flex: 1;"><div class="muted" style="font-size: 13px;">{{ $label }}</div><div style="font-size: 24px; font-weight: 600;">{{ $value }}</div></div>
        @endforeach
    </div>

    <div class="card">
        <h2>Aşamalara göre açık başvurular</h2>
        <div style="display: flex; gap: 18px; flex-wrap: wrap;">@foreach ($byStage as $s)<div><strong>{{ $s['count'] }}</strong> <span class="muted">{{ $s['label'] }}</span></div>@endforeach</div>
    </div>

    <div class="card" style="padding: 8px 22px;">
        <h2 style="margin-top: 14px;">İlan bazında</h2>
        <table>
            <thead><tr><th>İlan</th><th>Başvuru</th><th>Süren</th><th>İşe alınan</th><th>Olumsuz</th><th>Vazgeçen</th></tr></thead>
            <tbody>@forelse ($byPosting as $r)<tr><td>{{ $r['title'] }}</td><td>{{ $r['total'] }}</td><td>{{ $r['open'] }}</td><td>{{ $r['hired'] }}</td><td>{{ $r['rejected'] }}</td><td>{{ $r['withdrawn'] }}</td></tr>@empty<tr><td colspan="6" class="muted">Veri yok.</td></tr>@endforelse</tbody>
        </table>
    </div>

    <div class="card" style="padding: 8px 22px;">
        <h2 style="margin-top: 14px;">Başvuru kaynakları</h2>
        <table>
            <thead><tr><th>Kaynak</th><th>Başvuru</th><th>İşe alınan</th></tr></thead>
            <tbody>@forelse ($bySource as $r)<tr><td>{{ $r['source'] }}</td><td>{{ $r['total'] }}</td><td>{{ $r['hired'] }}</td></tr>@empty<tr><td colspan="3" class="muted">Veri yok.</td></tr>@endforelse</tbody>
        </table>
    </div>
@endsection
