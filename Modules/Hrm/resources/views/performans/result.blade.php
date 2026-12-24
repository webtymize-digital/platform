@extends('hrm::layout')

@section('title', $employee->fullName())

@section('hrm')
    <div class="head"><h1>{{ $employee->fullName() }} – {{ $cycle->name }}</h1></div>
    @include('hrm::performans.tabs')

    <div style="display: flex; gap: 12px; flex-wrap: wrap;">
        @foreach (\Modules\Hrm\Models\HrmReview::TYPES as $type => $label)
            @php($t = $results['types'][$type])
            @php($hidden = in_array($type, ['peer', 'subordinate'], true) && ! $manage && $t['count'] < $minAnonymous)
            <div class="card" style="min-width: 170px; flex: 1;">
                <div class="muted" style="font-size: 13px;">{{ $label }}</div>
                <div style="font-size: 24px; font-weight: 600;">{{ $hidden ? '—' : ($t['mean'] ?? '—') }}</div>
                <div class="muted" style="font-size: 12px;">{{ $hidden ? ($t['count'] > 0 ? 'Gizlilik için en az '.$minAnonymous.' yanıt gerekir' : 'Yanıt yok') : $t['count'].' yanıt' }}</div>
            </div>
        @endforeach
        <div class="card" style="min-width: 170px; flex: 1;"><div class="muted" style="font-size: 13px;">Genel puan</div><div style="font-size: 24px; font-weight: 600;">{{ $results['overall'] ?? '—' }}</div></div>
    </div>

    @if ($cycle->form)
        <div class="card" style="padding: 8px 22px;">
            <h2 style="margin-top: 14px;">Maddelere göre ortalamalar</h2>
            <table>
                <thead><tr><th>Madde</th>@foreach (\Modules\Hrm\Models\HrmReview::TYPES as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
                <tbody>@foreach ($cycle->form->items as $item)<tr><td>{{ $item->title }}</td>@foreach (array_keys(\Modules\Hrm\Models\HrmReview::TYPES) as $type)<td>{{ $itemMeans[$item->id][$type] ?? '—' }}</td>@endforeach</tr>@endforeach</tbody>
            </table>
        </div>
    @endif

    @if ($comments->isNotEmpty())
        <div class="card">
            <h2>Yorumlar</h2>
            @foreach ($comments as $c)
                <div style="margin-bottom: 8px;"><strong>{{ \Modules\Hrm\Models\HrmReview::TYPES[$c->type] }}@if ($manage && $c->type !== 'self') · {{ $c->reviewer->fullName() }}@endif</strong><div style="white-space: pre-line;">{{ $c->comment }}</div></div>
            @endforeach
        </div>
    @endif

    @if ($goals->isNotEmpty())
        <div class="card">
            <h2>Dönem hedefleri</h2>
            @foreach ($goals as $g)<div>{{ $g->title }} · %{{ $g->progress() }}</div>@endforeach
        </div>
    @endif
@endsection
