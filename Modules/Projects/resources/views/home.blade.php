@extends('projects::layout')

@section('title', 'Ana Sayfa')

@section('projects')
    <div class="head">
        <h1>Ana Sayfa</h1>
        <div class="pj-inline">
            <a class="btn" href="{{ route('projects.calendar') }}">Takvim</a>
            <a class="btn accent" href="{{ route('projects.projects.index') }}">Tüm Projeler</a>
        </div>
    </div>

    @if (session('status'))<div class="alert">{{ session('status') }}</div>@endif

    <details style="margin-bottom:16px;">
        <summary style="cursor:pointer;font-size:14px;color:var(--primary);font-weight:600;">Kartları düzenle</summary>
        <form method="POST" action="{{ route('projects.preferences.cards') }}" class="card" style="margin-top:8px;">
            @csrf @method('PUT')
            <div class="muted" style="font-size:13px;margin-bottom:8px;">Ana sayfada görmek istediğiniz kartları işaretleyin.</div>
            @foreach (\Modules\Projects\Models\ProjectUserPreference::CARDS as $key => $label)
                <label style="display:inline-block;margin-right:18px;"><input type="checkbox" name="cards[]" value="{{ $key }}" @checked(! $prefs->hides($key))> {{ $label }}</label>
            @endforeach
            <div style="margin-top:10px;"><button type="submit" class="btn accent">Kaydet</button></div>
        </form>
    </details>

    @unless ($prefs->hides('stats'))
        <div class="pj-stats">
            <div class="pj-stat"><b>{{ $stats['projects'] }}</b><span>Proje</span></div>
            <div class="pj-stat"><b>{{ $stats['open'] }}</b><span>Açık görev</span></div>
            <div class="pj-stat"><b>{{ $stats['mine'] }}</b><span>Bana atanan</span></div>
            <div class="pj-stat {{ $stats['overdue'] ? 'warn' : '' }}"><b>{{ $stats['overdue'] }}</b><span>Geciken görev</span></div>
        </div>
    @endunless

    @unless ($prefs->hides('mine'))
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
    @endunless

    @unless ($prefs->hides('soon'))
        <div class="card">
            <h2>Bu hafta teslim</h2>
            @forelse ($soon as $t)
                <div style="display:flex;gap:10px;align-items:center;padding:8px 0;border-bottom:1px solid #f0f0f5;flex-wrap:wrap;">
                    <a href="{{ route('projects.boards.show', [$t->project_id, $t->board_id, 'gorev' => $t->id]) }}" style="font-weight:600;flex:1 1 220px;">{{ $t->title }}</a>
                    <span class="muted" style="font-size:13px;">{{ $t->project->name }}</span>
                    <span class="pj-pill">{{ $t->due_date->format('d.m.Y') }}</span>
                </div>
            @empty
                <div class="pj-empty">Önümüzdeki 7 günde teslim edilecek görev yok.</div>
            @endforelse
        </div>
    @endunless

    @unless ($prefs->hides('progress'))
        <div class="card">
            <h2>Proje ilerlemesi</h2>
            @forelse ($progress as $p)
                @php $pct = $p->total_count ? (int) round($p->done_count / $p->total_count * 100) : 0; @endphp
                <a href="{{ route('projects.projects.open', $p->id) }}" style="display:block;text-decoration:none;color:inherit;padding:8px 0;">
                    <div style="display:flex;justify-content:space-between;font-size:14px;"><b>{{ $p->name }}</b><span class="muted">{{ $p->done_count }} / {{ $p->total_count }} · %{{ $pct }}</span></div>
                    <div style="height:8px;background:#ececf2;border-radius:99px;margin-top:5px;"><div style="height:8px;width:{{ $pct }}%;background:{{ $p->color }};border-radius:99px;"></div></div>
                </a>
            @empty
                <div class="pj-empty">Henüz bir projeniz yok.</div>
            @endforelse
        </div>
    @endunless

    @unless ($prefs->hides('projects'))
        <div class="card">
            <h2>Projelerim</h2>
            @if ($projects->isEmpty())
                <div class="pj-empty">Henüz bir projeniz yok.</div>
            @else
                <div class="pj-grid">
                    @foreach ($projects as $p)
                        <a class="pj-card" style="--pc: {{ $p->color }}" href="{{ route('projects.projects.open', $p->id) }}">
                            <h3>{{ $p->name }}</h3>
                            <div class="pj-meta"><span class="pj-pill">{{ $p->statusLabel() }}</span></div>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    @endunless

    @unless ($prefs->hides('activity'))
        <div class="card">
            <h2>Son Hareketler</h2>
            @forelse ($activities as $a)
                <ul class="pj-feed"><li>{{ $a->actor_name ?? 'Sistem' }} · {{ $a->summary }}<small>{{ $a->created_at?->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</small></li></ul>
            @empty
                <div class="pj-empty">Henüz hareket yok.</div>
            @endforelse
        </div>
    @endunless
@endsection
