@extends('crm::layout')

@section('title', 'Raporlar')

@section('crm')
    <div class="head"><h1>Raporlar</h1></div>
    <form method="GET" class="cr-toolbar">
        <label style="font-size:13px;">Başlangıç <input type="date" name="bas" value="{{ $from }}"></label>
        <label style="font-size:13px;">Bitiş <input type="date" name="son" value="{{ $to }}"></label>
        <button class="btn ghost small" type="submit">Göster</button>
    </form>

    <div class="cr-stats">
        <div class="cr-stat"><b>{{ $created }}</b><span>Açılan fırsat</span></div>
        <div class="cr-stat"><b>{{ $wonCount }}</b><span>Kazanılan</span></div>
        <div class="cr-stat"><b>{{ $lostCount }}</b><span>Kaybedilen</span></div>
        <div class="cr-stat"><b>{{ $rate !== null ? '%'.$rate : '—' }}</b><span>Kazanma oranı</span></div>
        @foreach ($wonSums as $cur => $sum)<div class="cr-stat"><b>{{ number_format((float) $sum, 0, ',', '.') }}</b><span>Kazanılan tutar ({{ $cur }})</span></div>@endforeach
    </div>

    <div class="cr-cols">
        <div class="card">
            <h2>Aylık kazanılan tutar (₺)</h2>
            @foreach ($months as $m)
                <div style="margin:8px 0;">
                    <div style="display:flex;justify-content:space-between;font-size:13px;"><span>{{ $m['label'] }}</span><b>{{ number_format($m['sum'], 0, ',', '.') }}</b></div>
                    <div style="background:#ececf3;border-radius:6px;height:10px;overflow:hidden;"><div style="height:10px;width:{{ round($m['sum'] / $monthMax * 100) }}%;background:var(--ok);"></div></div>
                </div>
            @endforeach
        </div>
        <div class="card">
            <h2>Kaynağa göre potansiyeller</h2>
            @if ($leadRows->isEmpty())
                <div class="cr-empty">Bu aralıkta potansiyel yok.</div>
            @else
                <table class="cr-table"><thead><tr><th>Kaynak</th><th>Potansiyel</th><th>Çevrilen</th></tr></thead><tbody>
                    @foreach ($leadRows as $r)<tr><td>{{ $r['name'] }}</td><td>{{ $r['n'] }}</td><td>{{ $r['c'] }}</td></tr>@endforeach
                </tbody></table>
            @endif
        </div>
    </div>

    <div class="card" style="padding:0;overflow-x:auto;">
        <h2 style="padding:16px 16px 0;">Kullanıcılara göre</h2>
        @if ($users->isEmpty())
            <div class="cr-empty">Henüz veri yok.</div>
        @else
            <table class="cr-table">
                <thead><tr><th>Kullanıcı</th><th>Açık fırsat</th><th>Kazanılan (aralık)</th><th>Açık görev</th><th>Geciken görev</th></tr></thead>
                <tbody>@foreach ($users as $u)<tr><td>{{ $u['name'] }}</td><td>{{ $u['open'] }}</td><td>{{ $u['won'] }}</td><td>{{ $u['tasks'] }}</td><td @if ($u['late']) style="color:var(--danger);font-weight:600;" @endif>{{ $u['late'] }}</td></tr>@endforeach</tbody>
            </table>
        @endif
    </div>
@endsection
