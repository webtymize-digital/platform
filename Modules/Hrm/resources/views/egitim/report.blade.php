@extends('hrm::layout')

@section('title', 'Eğitim Raporu')

@section('hrm')
    <div class="head"><h1>Eğitim Raporu</h1></div>
    @include('hrm::egitim.tabs')

    <div class="card">
        <form method="GET" action="{{ route('hrm.egitim.report') }}" style="display: flex; gap: 10px; align-items: end; margin: 0;">
            <label>Yıl<br><input type="number" name="yil" value="{{ $year }}" min="2000" max="2100" style="width: 100px;"></label>
            <button type="submit" class="btn">Göster</button>
            @if ($canExport)
                <a href="{{ route('hrm.egitim.report.export', ['yil' => $year, 'tur' => 'egitim']) }}" class="btn ghost">Eğitim CSV</a>
                <a href="{{ route('hrm.egitim.report.export', ['yil' => $year, 'tur' => 'personel']) }}" class="btn ghost">Personel CSV</a>
            @endif
        </form>
    </div>

    <div class="card" style="padding: 8px 22px;">
        <h2 style="margin-top: 14px;">Eğitimlere Göre Katılım</h2>
        <table>
            <thead><tr><th>Eğitim</th><th>Tarih</th><th>Atanan</th><th>Katılan</th><th>Tamamlayan</th><th>Tamamlama</th>@if ($surveyOn)<th>Anket</th>@endif</tr></thead>
            <tbody>
                @forelse ($byTraining as $r)
                    <tr><td><a href="{{ route('hrm.egitim.show', ['id' => $r['id']]) }}">{{ $r['title'] }}</a><br><span class="muted" style="font-size: 12px;">{{ $r['category'] }} · {{ $r['status'] }}</span></td><td>{{ $r['date'] }}</td><td>{{ $r['assigned'] }}</td><td>{{ $r['attended'] }}</td><td>{{ $r['completed'] }}</td><td>%{{ $r['rate'] }}</td>@if ($surveyOn)<td>{{ $r['survey'] ?? '—' }}</td>@endif</tr>
                @empty
                    <tr><td colspan="7" class="muted">Bu yıl için eğitim yok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card" style="padding: 8px 22px;">
        <h2 style="margin-top: 14px;">Kategorilere Göre</h2>
        <table>
            <thead><tr><th>Kategori</th><th>Eğitim</th><th>Atanan</th><th>Tamamlayan</th></tr></thead>
            <tbody>@forelse ($byCategory as $r)<tr><td>{{ $r['name'] }}</td><td>{{ $r['trainings'] }}</td><td>{{ $r['assigned'] }}</td><td>{{ $r['completed'] }}</td></tr>@empty<tr><td colspan="4" class="muted">Kayıt yok.</td></tr>@endforelse</tbody>
        </table>
    </div>

    <div class="card" style="padding: 8px 22px;">
        <h2 style="margin-top: 14px;">Personele Göre</h2>
        <table>
            <thead><tr><th>Personel</th><th>Departman</th><th>Atanan</th><th>Katıldığı</th><th>Tamamladığı</th><th>Saat</th></tr></thead>
            <tbody>@forelse ($byEmployee as $r)<tr><td><a href="{{ route('hrm.egitim.history', ['employeeId' => $r['id']]) }}">{{ $r['name'] }}</a></td><td>{{ $r['department'] }}</td><td>{{ $r['assigned'] }}</td><td>{{ $r['attended'] }}</td><td>{{ $r['completed'] }}</td><td>{{ rtrim(rtrim(number_format($r['hours'], 1, ',', '.'), '0'), ',') ?: '0' }}</td></tr>@empty<tr><td colspan="6" class="muted">Kayıt yok.</td></tr>@endforelse</tbody>
        </table>
    </div>
@endsection
