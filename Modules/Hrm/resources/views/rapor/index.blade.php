@extends('hrm::layout')

@section('title', 'Raporlar')

@section('hrm')
    <div class="head"><h1>Raporlama ve analitik</h1></div>
    @include('hrm::rapor.tabs')

    @if (empty($sources))
        <div class="card"><p class="muted" style="margin: 0;">Raporunu görebileceğiniz bir modül yok.</p></div>
    @else
        <div class="no-print" style="display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 12px;">
            @foreach ($sources as $key => $def)
                <a href="{{ route('hrm.rapor.index', ['alan' => $key, 'baslangic' => $from->toDateString(), 'bitis' => $to->toDateString(), 'departman' => $dept, 'pozisyon' => $pos]) }}" class="btn small {{ $area === $key ? 'accent' : 'ghost' }}">{{ $def['label'] }}</a>
            @endforeach
        </div>

        <div class="card no-print">
            <form method="GET" action="{{ route('hrm.rapor.index') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0;">
                <input type="hidden" name="alan" value="{{ $area }}">
                <label>Başlangıç<br><input type="date" name="baslangic" value="{{ $from->toDateString() }}" style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                <label>Bitiş<br><input type="date" name="bitis" value="{{ $to->toDateString() }}" style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                <label>Departman<br><select name="departman"><option value="">Tümü</option>@foreach ($departments as $d)<option value="{{ $d->id }}" @selected($dept === $d->id)>{{ $d->name }}</option>@endforeach</select></label>
                <label>Pozisyon<br><select name="pozisyon"><option value="">Tümü</option>@foreach ($positions as $p)<option value="{{ $p->id }}" @selected($pos === $p->id)>{{ $p->name }}</option>@endforeach</select></label>
                <button type="submit" class="btn">Göster</button>
                <button type="button" class="btn ghost" onclick="window.print()">Yazdır / PDF</button>
                @if ($canExport)<a href="{{ route('hrm.rapor.export', ['alan' => $area, 'baslangic' => $from->toDateString(), 'bitis' => $to->toDateString(), 'departman' => $dept, 'pozisyon' => $pos]) }}" class="btn ghost">Excel (CSV)</a>@endif
            </form>
        </div>

        <p class="muted" style="font-size: 13px;">{{ $sources[$area]['label'] }} · {{ $from->format('d.m.Y') }} – {{ $to->format('d.m.Y') }}</p>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 14px;">
            @foreach ($sections as $s)
                @include('hrm::rapor.result', ['title' => $s['title'], 'group' => $s['group'], 'result' => $s['result']])
            @endforeach
        </div>

        @if ($remaining)
            <div class="card" style="padding: 8px 22px;">
                <h2 style="margin-top: 14px;">Kalan izinler ({{ $remaining['year'] }})</h2>
                <table>
                    <thead><tr><th>Personel</th>@foreach ($remaining['types'] as $t)<th>{{ $t->name }}</th>@endforeach</tr></thead>
                    <tbody>@foreach ($remaining['rows'] as $r)<tr><td>{{ $r['name'] }}</td>@foreach ($r['cells'] as $c)<td>{{ $c === null ? '—' : rtrim(rtrim(number_format($c, 1, ',', '.'), '0'), ',') }}</td>@endforeach</tr>@endforeach</tbody>
                </table>
            </div>
        @endif
    @endif
@endsection
