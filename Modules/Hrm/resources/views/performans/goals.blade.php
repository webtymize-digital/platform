@extends('hrm::layout')

@section('title', 'Hedefler')

@section('hrm')
    <div class="head">
        <h1>Hedefler</h1>
        @if ($canCreate)<a href="{{ route('hrm.performans.goals.create') }}" class="btn accent">Hedef Ekle</a>@endif
    </div>
    @include('hrm::performans.tabs')

    <div class="card">
        <form method="GET" action="{{ route('hrm.performans.goals.index') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0;">
            <label>Durum<br><select name="durum"><option value="all">Tümü</option>@foreach (\Modules\Hrm\Models\HrmGoal::STATUS_LABELS as $k => $l)<option value="{{ $k }}" @selected($filters['status'] === $k)>{{ $l }}</option>@endforeach</select></label>
            <label>Tür<br><select name="tur"><option value="all">Tümü</option><option value="employee" @selected($filters['kind'] === 'employee')>Personel</option><option value="department" @selected($filters['kind'] === 'department')>Departman</option></select></label>
            <label>Dönem<br><select name="donem"><option value="0">Tümü</option>@foreach ($cycles as $c)<option value="{{ $c->id }}" @selected($filters['cycle'] === $c->id)>{{ $c->name }}</option>@endforeach</select></label>
            <button type="submit" class="btn">Filtrele</button>
            @if ($pendingCount > 0)<a href="{{ route('hrm.performans.goals.index', ['durum' => 'pending']) }}" class="btn ghost">Onay bekleyenler ({{ $pendingCount }})</a>@endif
        </form>
    </div>

    <div class="card" style="padding: 8px 22px;">
        @if ($goals->isEmpty())
            <p class="muted" style="padding: 14px 0;">Hedef yok.</p>
        @else
            <table>
                <thead><tr><th>Hedef</th><th>Kime ait</th><th>İlerleme</th><th>Bitiş</th><th>Durum</th><th></th></tr></thead>
                <tbody>
                    @foreach ($goals as $g)
                        <tr>
                            <td><a href="{{ route('hrm.performans.goals.show', ['id' => $g->id]) }}"><strong>{{ $g->title }}</strong></a></td>
                            <td>{{ $g->scope_type === 'department' ? 'Departman: '.$g->department?->name : $g->employee?->fullName() }}</td>
                            <td style="min-width: 150px;"><div style="background: #eee; border-radius: 6px; height: 8px;"><div style="background: var(--accent, #d97757); width: {{ $g->progress() }}%; height: 8px; border-radius: 6px;"></div></div><span class="muted" style="font-size: 12px;">%{{ $g->progress() }} ({{ rtrim(rtrim(number_format($g->current_value, 2, ',', '.'), '0'), ',') }} / {{ rtrim(rtrim(number_format($g->target_value, 2, ',', '.'), '0'), ',') }} {{ $g->unit }})</span></td>
                            <td>{{ $g->due_date?->format('d.m.Y') }}</td>
                            <td><span class="pill {{ in_array($g->status, ['active', 'completed'], true) ? 'active' : ($g->status === 'pending' ? 'role' : 'disabled') }}">{{ \Modules\Hrm\Models\HrmGoal::STATUS_LABELS[$g->status] }}</span></td>
                            <td style="white-space: nowrap;">
                                @if ($g->can_decide)
                                    <form method="POST" action="{{ route('hrm.performans.goals.approve', ['id' => $g->id]) }}" class="inline">@csrf<button type="submit" class="btn small">Onayla</button></form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div style="padding: 10px 0;">{{ $goals->links() }}</div>
        @endif
    </div>
@endsection
