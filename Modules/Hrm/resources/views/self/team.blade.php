@extends('hrm::layout')

@section('title', 'Ekibim')

@section('hrm')
    <div class="head">
        <h1>Ekibim</h1>
        <div>
            <a href="{{ route('hrm.self_servis.index') }}" class="btn ghost">Benim Sayfam</a>
            @if ($calendar)<a href="{{ route('hrm.izin.calendar') }}" class="btn ghost">Ekip Takvimi</a>@endif
            @if ($izin && $pending > 0)<a href="{{ route('hrm.izin.index', ['durum' => 'pending']) }}" class="btn accent">Onay bekleyen izinler ({{ $pending }})</a>@endif
        </div>
    </div>

    <div class="card" style="padding: 8px 22px;">
        @if ($team->isEmpty())
            <p class="muted" style="margin: 14px 0;">Ekibinizde personel yok.</p>
        @else
            <table>
                <thead><tr><th>Personel</th><th>Departman</th><th>Pozisyon</th><th>Bugün</th></tr></thead>
                <tbody>
                    @foreach ($team as $m)
                        <tr>
                            <td>{{ $m->fullName() }}<br><span class="muted" style="font-size: 12px;">{{ $m->employee_number }}</span></td>
                            <td>{{ $m->department?->name ?? '—' }}</td>
                            <td>{{ $m->position?->name ?? '—' }}</td>
                            <td>@if (in_array($m->id, $onLeave, true))<span class="pill role">İzinde</span>@else<span class="muted">—</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
