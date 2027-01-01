@extends('projects::layout')

@section('title', $project->name)

@section('projects')
    @php($defaultBoard = $project->boards->firstWhere('is_default', true) ?? $project->boards->first())
    <div class="head">
        <h1 class="page-sub">{{ $project->name }}</h1>
        <div class="pj-inline">
            @if ($defaultBoard)<a class="btn accent" href="{{ route('projects.boards.show', [$project->id, $defaultBoard->id]) }}">Panoyu Aç</a>@endif
            @if ($canManage)
                <a class="btn ghost" href="{{ route('projects.projects.edit', $project->id) }}">Düzenle</a>
                <a class="btn ghost" href="{{ route('projects.automations.index', $project->id) }}">Otomasyon</a>
                @if ($project->isArchived())
                    <form method="POST" action="{{ route('projects.projects.restore', $project->id) }}">@csrf<button class="btn ghost" type="submit">Arşivden Çıkar</button></form>
                @else
                    <form method="POST" action="{{ route('projects.projects.archive', $project->id) }}" onsubmit="return confirm('Proje arşive taşınsın mı?')">@csrf<button class="btn ghost" type="submit">Arşivle</button></form>
                @endif
            @endif
        </div>
    </div>

    <div class="muted" style="margin: -6px 0 16px; font-size: 14px; display:flex; gap:8px 14px; flex-wrap:wrap; align-items:center;">
        <span class="pj-pill">{{ $project->statusLabel() }}</span>
        @if ($project->isArchived())<span class="pj-pill">Arşivde</span>@endif
        <span>Yönetici: {{ $project->manager?->user?->name ?? '—' }}</span>
        @if ($project->start_date || $project->end_date)<span>{{ $project->start_date?->format('d.m.Y') ?? '—' }} → {{ $project->end_date?->format('d.m.Y') ?? '—' }}</span>@endif
    </div>
    @if ($project->description)<p style="white-space:pre-line;margin:0 0 18px;max-width:820px;">{{ $project->description }}</p>@endif

    <div class="pj-stats">
        <div class="pj-stat"><b>%{{ $stats['percent'] }}</b><span>Tamamlanma</span></div>
        <div class="pj-stat"><b>{{ $stats['open'] }}</b><span>Açık görev</span></div>
        <div class="pj-stat"><b>{{ $stats['done'] }}</b><span>Tamamlanan</span></div>
        <div class="pj-stat {{ $stats['overdue'] ? 'warn' : '' }}"><b>{{ $stats['overdue'] }}</b><span>Geciken</span></div>
        <div class="pj-stat"><b>{{ $stats['unassigned'] }}</b><span>Atanmamış</span></div>
    </div>

    <div class="card">
        <h2>Son Hareketler</h2>
        <ul class="pj-feed">
            @forelse ($activities as $a)<li>{{ $a->actor_name ?? 'Sistem' }} · {{ $a->summary }}<small>{{ $a->created_at?->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</small></li>@empty<li class="muted">Henüz hareket yok.</li>@endforelse
        </ul>
    </div>
@endsection
