@extends('hrm::layout')

@section('title', 'İzin takvimi')

@php
    $monthNames = ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
@endphp

@section('hrm')
    <div class="head"><h1>İzin takvimi</h1></div>
    @include('hrm::izin.tabs')

    <div class="card" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
        <a href="{{ route('hrm.izin.calendar', ['ay' => $prev, 'departman' => $department ?: null]) }}" class="btn small ghost">‹</a>
        <strong>{{ $monthNames[$first->month - 1] }} {{ $first->year }}</strong>
        <a href="{{ route('hrm.izin.calendar', ['ay' => $next, 'departman' => $department ?: null]) }}" class="btn small ghost">›</a>
        @if ($departments->isNotEmpty())
            <form method="GET" action="{{ route('hrm.izin.calendar') }}" style="display: inline-flex; gap: 8px; margin: 0 0 0 14px;">
                <input type="hidden" name="ay" value="{{ $month }}">
                <select name="departman" onchange="this.form.submit()">
                    <option value="">Tüm departmanlar</option>
                    @foreach ($departments as $d)
                        <option value="{{ $d->id }}" @selected($department === $d->id)>{{ str_repeat('— ', $d->depth) }}{{ $d->name }}</option>
                    @endforeach
                </select>
            </form>
        @endif
        <span class="muted" style="font-size: 13px; margin-left: auto;"><span style="color: var(--ok);">■</span> onaylı &nbsp; <span style="color: var(--accent);">■</span> onay bekliyor &nbsp; <span style="color: #bbb;">■</span> hafta sonu / tatil</span>
    </div>

    <div class="card" style="padding: 12px; overflow-x: auto;">
        @if (empty($rows))
            <p class="muted" style="margin: 8px;">Bu ayda izinli kimse yok.</p>
        @else
            <table style="font-size: 12px; min-width: 900px;">
                <thead>
                    <tr><th style="min-width: 150px;">Personel</th>@foreach ($days as $d)<th style="padding: 6px 2px; text-align: center; {{ $d->dayOfWeekIso >= 6 ? 'color: #aaa;' : '' }}">{{ $d->day }}</th>@endforeach</tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>{{ $row['employee']->fullName() }}</td>
                            @foreach ($days as $d)
                                @php $key = $d->toDateString(); $cell = $row['cells'][$key] ?? null; $off = $d->dayOfWeekIso >= 6 || isset($holidays[$key]); @endphp
                                <td title="{{ $cell ? ($row['titles'][$key] ?? '') : (isset($holidays[$key]) ? $holidays[$key] : '') }}" style="padding: 0; border-left: 1px solid var(--line); background: {{ $cell === 'approved' ? 'var(--ok)' : ($cell === 'pending' ? 'var(--accent)' : ($off ? '#eee' : 'transparent')) }};">&nbsp;</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
