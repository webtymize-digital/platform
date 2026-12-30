@extends('projects::layout')

@section('title', 'Projeler')

@section('projects')
    <div class="head">
        <h1>Projeler</h1>
        @if (app(\Modules\Projects\Support\ProjectsAccess::class)->canCreateProject() && ! $archived)
            <a class="btn accent" href="{{ route('projects.projects.create') }}">Yeni Proje</a>
        @endif
    </div>

    <form method="GET" class="pj-toolbar" style="display: flex;">
        <input type="search" name="q" value="{{ $q }}" placeholder="Proje ara…">
        <select name="durum" onchange="this.form.submit()">
            <option value="">Tüm durumlar</option>
            @foreach (\Modules\Projects\Models\Project::STATUS_LABELS as $k => $l)<option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>@endforeach
        </select>
        <select name="arsiv" onchange="this.form.submit()">
            <option value="0" @selected(! $archived)>Aktif projeler</option>
            <option value="1" @selected($archived)>Arşiv</option>
        </select>
        <button class="btn ghost small" type="submit">Ara</button>
    </form>

    @if ($projects->isEmpty())
        <div class="card pj-empty">
            <svg viewBox="0 0 24 24"><path d="M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z"/></svg>
            <div>{{ $archived ? 'Arşivde proje yok.' : 'Henüz görebileceğiniz bir proje yok.' }}</div>
        </div>
    @else
        <div class="pj-grid">
            @foreach ($projects as $p)
                @php($c = $counts[$p->id] ?? null)
                @php($pct = $c && $c->total ? (int) round($c->done / $c->total * 100) : 0)
                <a class="pj-card" style="--pc: {{ $p->color }}" href="{{ route('projects.projects.show', $p->id) }}">
                    <h3>{{ $p->name }}</h3>
                    <div class="muted" style="font-size:13px;">{{ $p->manager?->user?->name ? 'Yönetici: '.$p->manager->user->name : 'Yönetici atanmadı' }}</div>
                    <div class="pj-meta"><span class="pj-pill">{{ $p->statusLabel() }}</span><span class="pj-pill p-{{ $p->priority }}">{{ $p->priorityLabel() }}</span>@if ($p->end_date)<span>Bitiş {{ $p->end_date->format('d.m.Y') }}</span>@endif</div>
                    <div class="pj-bar"><i style="width: {{ $pct }}%"></i></div>
                    <div class="muted" style="font-size:12px;margin-top:4px;">{{ $c ? $c->done.' / '.$c->total.' görev' : 'Görev yok' }} · %{{ $pct }}</div>
                </a>
            @endforeach
        </div>
    @endif
@endsection
