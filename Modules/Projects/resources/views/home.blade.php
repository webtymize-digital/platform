@extends('projects::layout')

@section('title', 'Ana Sayfa')

@section('projects')
    <div class="head"><h1>Ana Sayfa</h1><a class="btn accent" href="{{ route('projects.projects.index') }}">Tüm Projeler</a></div>

    <div class="pj-stats">
        <div class="pj-stat"><b>{{ $stats['projects'] }}</b><span>Proje</span></div>
        <div class="pj-stat"><b>{{ $stats['open'] }}</b><span>Açık görev</span></div>
        <div class="pj-stat"><b>{{ $stats['mine'] }}</b><span>Bana atanan</span></div>
        <div class="pj-stat {{ $stats['overdue'] ? 'warn' : '' }}"><b>{{ $stats['overdue'] }}</b><span>Geciken görev</span></div>
    </div>

    <div class="card">
        <h2>Görevlerim</h2>
        @forelse ($mine as $t)
            <div style="display:flex;gap:10px;align-items:center;padding:8px 0;border-bottom:1px solid #f0f0f5;flex-wrap:wrap;">
                <a href="{{ route('projects.boards.show', [$t->project_id, $t->board_id, 'gorev' => $t->id]) }}" style="font-weight:600;flex:1 1 220px;">{{ $t->title }}</a>
                <span class="muted" style="font-size:13px;">{{ $t->project->name }} · {{ $t->column->name }}</span>
                @if ($t->due_date)<span class="pj-pill {{ $t->isOverdue() ? 'late' : '' }}">{{ $t->due_date->format('d.m.Y') }}</span>@endif
            </div>
        @empty
            <div class="pj-empty">Size atanmış açık görev yok.</div>
        @endforelse
    </div>

    <div class="card">
        <h2>Projelerim</h2>
        @if ($projects->isEmpty())
            <div class="pj-empty">Henüz bir projeniz yok.</div>
        @else
            <div class="pj-grid">
                @foreach ($projects as $p)
                    <a class="pj-card" style="--pc: {{ $p->color }}" href="{{ route('projects.projects.show', $p->id) }}">
                        <h3>{{ $p->name }}</h3>
                        <div class="pj-meta"><span class="pj-pill">{{ $p->statusLabel() }}</span></div>
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    <div class="card">
        <h2>Son Hareketler</h2>
        @forelse ($activities as $a)
            <ul class="pj-feed"><li>{{ $a->actor_name ?? 'Sistem' }} · {{ $a->summary }}<small>{{ $a->created_at?->format('d.m.Y H:i') }}</small></li></ul>
        @empty
            <div class="pj-empty">Henüz hareket yok.</div>
        @endforelse
    </div>
@endsection
