@extends('crm::layout')

@section('title', 'İçe Aktarma Sonucu')

@section('crm')
    <div class="head"><h1>{{ $label }} · Aktarma sonucu</h1></div>

    <div class="card" style="max-width: 760px;">
        <div style="display:flex;gap:18px;flex-wrap:wrap;margin-bottom:12px;">
            <div><div class="muted" style="font-size:12px;">Toplam satır</div><div style="font-size:24px;font-weight:700;">{{ $summary['total'] }}</div></div>
            <div><div class="muted" style="font-size:12px;">Eklendi</div><div style="font-size:24px;font-weight:700;color:var(--ok);">{{ $summary['created'] }}</div></div>
            <div><div class="muted" style="font-size:12px;">Mükerrer (atlandı)</div><div style="font-size:24px;font-weight:700;">{{ $summary['duplicates'] }}</div></div>
            <div><div class="muted" style="font-size:12px;">Hatalı</div><div style="font-size:24px;font-weight:700;color:{{ $summary['failed'] ? 'var(--danger)' : 'inherit' }};">{{ $summary['failed'] }}</div></div>
        </div>
        @if ($summary['created_companies'] > 0)<p style="margin:4px 0;">{{ $summary['created_companies'] }} yeni şirket oluşturuldu.</p>@endif
        @if ($summary['created_options'] > 0)<p style="margin:4px 0;">{{ $summary['created_options'] }} yeni liste değeri (kategori, sektör, kaynak ya da durum) eklendi.</p>@endif
        @foreach ($summary['warnings'] as $msg => $n)<p class="muted" style="margin:4px 0;font-size:13px;">⚠ {{ $msg }} ({{ $n }} kayıt)</p>@endforeach

        @if ($summary['report'])
            <h3 style="margin-top:16px;">Eklenmeyen satırlar</h3>
            <table class="cr-table">
                <thead><tr><th>Satır</th><th>Durum</th><th>Açıklama</th></tr></thead>
                <tbody>@foreach (array_slice($summary['report'], 0, 20) as [$line, $status, $why])<tr><td>{{ $line }}</td><td>{{ $status }}</td><td>{{ $why }}</td></tr>@endforeach</tbody>
            </table>
            @if (count($summary['report']) > 20)<p class="muted" style="font-size:12px;">İlk 20 satır gösteriliyor; tamamı raporda.</p>@endif
            @if ($reportToken)<p><a class="btn ghost small" href="{{ route('crm.import.report', $reportToken) }}">Raporu indir (CSV)</a> <span class="muted" style="font-size:12px;">Hatalı satırları düzeltip yeniden yükleyebilirsiniz; rapor 1 gün saklanır.</span></p>@endif
        @endif

        <div style="margin-top:16px;display:flex;gap:8px;flex-wrap:wrap;">
            <a class="btn accent" href="{{ route('crm.'.$tur.'.index') }}">{{ $label }} listesine git</a>
            <a class="btn ghost" href="{{ route('crm.import.index', ['tur' => $tur]) }}">Başka dosya aktar</a>
        </div>
    </div>
@endsection
