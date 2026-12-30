@extends('projects::layout')

@section('title', 'Takvim')

@php
    $q = fn (array $extra = []) => array_filter(array_merge(['gorunum' => $mode, 'tarih' => $date->toDateString(), 'proje' => $projectId ?: null, 'benim' => $mine ? 1 : null], $extra), fn ($v) => $v !== null);
    $chip = function ($t) {
        $url = route('projects.boards.show', [$t->project_id, $t->board_id, 'gorev' => $t->id]);
        $cls = 'cal-chip'.($t->completed_at ? ' done' : ($t->isOverdue() ? ' late' : ''));

        return '<a class="'.$cls.'" style="--pc:'.e($t->project->color).'" href="'.e($url).'" title="'.e($t->project->name.' · '.$t->title).'">'.e($t->title).'</a>';
    };
@endphp

@section('projects')
    <style>
        .cal-bar { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-bottom: 14px; }
        .cal-bar h2 { margin: 0 8px; font-size: 20px; color: var(--primary); min-width: 190px; }
        .cal-bar .seg a { display: inline-block; padding: 7px 14px; border: 1px solid #d6d6dc; background: #fff; text-decoration: none; color: var(--text); font-size: 14px; }
        .cal-bar .seg a:first-child { border-radius: 8px 0 0 8px; } .cal-bar .seg a:last-child { border-radius: 0 8px 8px 0; }
        .cal-bar .seg a.on { background: var(--primary); color: #fff; border-color: var(--primary); }
        .cal-grid { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 1px; background: #e4e4ea; border: 1px solid #e4e4ea; border-radius: 12px; overflow: hidden; }
        .cal-head { background: #f4f4f8; padding: 8px; font-size: 12px; font-weight: 700; color: var(--muted); text-align: center; }
        .cal-cell { background: #fff; min-height: 110px; padding: 6px; }
        .cal-cell.other { background: #fafafc; } .cal-cell.other .n { color: #b5b5c2; }
        .cal-cell.today { box-shadow: inset 0 0 0 2px var(--accent); }
        .cal-cell .n { font-size: 12px; font-weight: 700; color: #555; margin-bottom: 4px; display: block; }
        .cal-week .cal-cell { min-height: 260px; }
        .cal-chip { display: block; margin-bottom: 3px; padding: 3px 7px; border-radius: 6px; border-left: 4px solid var(--pc, var(--primary)); background: #f4f4f8; font-size: 12px; color: var(--text); text-decoration: none; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .cal-chip:hover { background: #e9e9f2; } .cal-chip.late { background: #fbe7e5; color: var(--danger); } .cal-chip.done { opacity: .55; text-decoration: line-through; }
        .cal-more { font-size: 11px; color: var(--muted); }
        .cal-day { background: #fff; border-radius: 12px; padding: 14px 18px; box-shadow: 0 1px 3px rgba(20,20,43,.06); }
        .cal-day .cal-chip { font-size: 14px; padding: 8px 10px; white-space: normal; }
        @media (max-width: 760px) { .cal-cell { min-height: 70px; padding: 3px; } .cal-chip { font-size: 10.5px; padding: 2px 4px; } }
    </style>

    <div class="head"><h1>Takvim</h1></div>

    <div class="cal-bar">
        <a class="btn ghost" href="{{ route('projects.calendar', $q(['tarih' => $prev])) }}">‹</a>
        <a class="btn ghost" href="{{ route('projects.calendar', $q(['tarih' => today()->toDateString()])) }}">Bugün</a>
        <a class="btn ghost" href="{{ route('projects.calendar', $q(['tarih' => $next])) }}">›</a>
        <h2>{{ $title }}</h2>
        <span class="seg">
            <a class="{{ $mode === 'ay' ? 'on' : '' }}" href="{{ route('projects.calendar', $q(['gorunum' => 'ay'])) }}">Ay</a><a class="{{ $mode === 'hafta' ? 'on' : '' }}" href="{{ route('projects.calendar', $q(['gorunum' => 'hafta'])) }}">Hafta</a><a class="{{ $mode === 'gun' ? 'on' : '' }}" href="{{ route('projects.calendar', $q(['gorunum' => 'gun'])) }}">Gün</a>
        </span>
        <form method="GET" action="{{ route('projects.calendar') }}" class="pj-inline" style="margin-left:auto;">
            <input type="hidden" name="gorunum" value="{{ $mode }}"><input type="hidden" name="tarih" value="{{ $date->toDateString() }}">
            <select name="proje" onchange="this.form.submit()">
                <option value="">Tüm projeler</option>
                @foreach ($projects as $p)<option value="{{ $p->id }}" @selected($projectId === $p->id)>{{ $p->name }}</option>@endforeach
            </select>
            <label style="margin:0;"><input type="checkbox" name="benim" value="1" @checked($mine) onchange="this.form.submit()"> Yalnızca bana atananlar</label>
        </form>
    </div>

    @if ($mode === 'gun')
        <div class="cal-day">
            @forelse ($tasksByDay[$date->toDateString()] ?? [] as $t)
                {!! $chip($t) !!}
            @empty
                <div class="pj-empty">Bu gün teslim edilecek görev yok.</div>
            @endforelse
        </div>
    @else
        <div class="cal-grid {{ $mode === 'hafta' ? 'cal-week' : '' }}">
            @foreach (['Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt', 'Paz'] as $d)<div class="cal-head">{{ $d }}</div>@endforeach
            @for ($cursor = $from->copy(); $cursor->lte($to); $cursor->addDay())
                @php $list = $tasksByDay[$cursor->toDateString()] ?? collect(); $limit = $mode === 'hafta' ? 50 : 4; @endphp
                <div class="cal-cell {{ $mode === 'ay' && $cursor->month !== $date->month ? 'other' : '' }} {{ $cursor->isToday() ? 'today' : '' }}">
                    <a class="n" href="{{ route('projects.calendar', $q(['gorunum' => 'gun', 'tarih' => $cursor->toDateString()])) }}" style="text-decoration:none;">{{ $cursor->day }}</a>
                    @foreach ($list->take($limit) as $t){!! $chip($t) !!}@endforeach
                    @if ($list->count() > $limit)<a class="cal-more" href="{{ route('projects.calendar', $q(['gorunum' => 'gun', 'tarih' => $cursor->toDateString()])) }}">+{{ $list->count() - $limit }} görev daha</a>@endif
                </div>
            @endfor
        </div>
    @endif
    <p class="muted" style="font-size:13px;margin-top:10px;">Görevler teslim tarihine göre gösterilir. Kırmızı: geciken, soluk: tamamlanan.</p>
@endsection
