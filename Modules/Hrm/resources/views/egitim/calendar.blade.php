@extends('hrm::layout')

@section('title', 'Eğitim Takvimi')

@section('hrm')
    <div class="head"><h1>Eğitim Takvimi</h1></div>
    @include('hrm::egitim.tabs')

    <div class="card">
        <div style="display: flex; gap: 10px; align-items: center; margin-bottom: 12px;">
            <a href="{{ route('hrm.egitim.calendar', ['ay' => $prev]) }}" class="btn small ghost">‹</a>
            <strong style="min-width: 140px; text-align: center;">{{ $title }}</strong>
            <a href="{{ route('hrm.egitim.calendar', ['ay' => $next]) }}" class="btn small ghost">›</a>
        </div>
        <div style="display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 4px;">
            @foreach (['Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt', 'Paz'] as $d)<div class="muted" style="font-size: 12px; text-align: center;">{{ $d }}</div>@endforeach
            @foreach ($cells as $cell)
                @if ($cell === null)
                    <div></div>
                @else
                    <div style="border: 1px solid #e6e6ea; border-radius: 6px; min-height: 84px; padding: 4px; font-size: 12px;">
                        <div class="muted">{{ $cell['day'] }}</div>
                        @foreach ($cell['items'] as $t)
                            <a href="{{ route('hrm.egitim.show', ['id' => $t->id]) }}" style="display: block; margin-top: 2px; background: #f3efe9; border-radius: 4px; padding: 2px 4px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="{{ $t->title }}">@if ($t->start_time){{ $t->start_time }} @endif{{ $t->title }}</a>
                        @endforeach
                    </div>
                @endif
            @endforeach
        </div>
    </div>
@endsection
