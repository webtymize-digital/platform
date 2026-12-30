@extends('projects::layout')

@section('title', 'Raporlar')

@section('projects')
    <style>
        .rp-bar { height: 10px; background: #ececf2; border-radius: 99px; overflow: hidden; }
        .rp-bar i { display: block; height: 10px; background: var(--primary); border-radius: 99px; }
        .rp-bar i.late { background: var(--danger); }
        .rp-cols { display: flex; align-items: flex-end; gap: 10px; height: 140px; padding-top: 10px; }
        .rp-col { flex: 1; text-align: center; font-size: 12px; color: var(--muted); }
        .rp-col i { display: block; background: var(--accent); border-radius: 6px 6px 0 0; min-height: 2px; margin-bottom: 4px; }
        .rp-col b { display: block; color: var(--text); }
    </style>

    <div class="head">
        <h1>Raporlar</h1>
        <form method="GET" action="{{ route('projects.reports') }}" class="pj-inline">
            <select name="proje" onchange="this.form.submit()"><option value="">Tüm projeler</option>@foreach ($projects as $p)<option value="{{ $p->id }}" @selected($projectId === $p->id)>{{ $p->name }}</option>@endforeach</select>
        </form>
    </div>

    <div class="pj-stats">
        <div class="pj-stat"><b>{{ $summary['open'] }}</b><span>Açık görev</span></div>
        <div class="pj-stat"><b>{{ $summary['done'] }}</b><span>Tamamlanan</span></div>
        <div class="pj-stat {{ $summary['overdue'] ? 'warn' : '' }}"><b>{{ $summary['overdue'] }}</b><span>Geciken</span></div>
        <div class="pj-stat"><b>{{ $summary['unassigned'] }}</b><span>Atanmamış açık görev</span></div>
    </div>

    <div class="card">
        <h2>Kişi bazlı iş yükü</h2>
        @php $max = max(1, (int) $workload->max('open')); @endphp
        @forelse ($workload as $w)
            <div style="padding:8px 0;border-bottom:1px solid #f0f0f5;">
                <div style="display:flex;justify-content:space-between;font-size:14px;flex-wrap:wrap;gap:6px;">
                    <b>{{ $w['name'] }}</b>
                    <span class="muted">{{ $w['open'] }} açık · <span style="{{ $w['late'] ? 'color:var(--danger);font-weight:600;' : '' }}">{{ $w['late'] }} geciken</span> · son 30 günde {{ $w['done30'] }} tamamlandı</span>
                </div>
                <div class="rp-bar" style="margin-top:5px;"><i class="{{ $w['late'] ? 'late' : '' }}" style="width:{{ round($w['open'] / $max * 100) }}%"></i></div>
            </div>
        @empty
            <div class="pj-empty">Kişilere atanmış görev yok.</div>
        @endforelse
    </div>

    <div class="card">
        <h2>Haftalık tamamlanan görevler (son 8 hafta)</h2>
        @php $wmax = max(1, (int) $weekly->max()); @endphp
        <div class="rp-cols">
            @foreach ($weekly as $weekStart => $count)
                <div class="rp-col"><b>{{ $count }}</b><i style="height:{{ max(2, round($count / $wmax * 100)) }}px"></i>{{ \Carbon\Carbon::parse($weekStart)->format('d.m') }}</div>
            @endforeach
        </div>
        <div class="muted" style="font-size:12px;margin-top:6px;">Her sütun, o tarihte başlayan haftadır.</div>
    </div>

    <div class="card">
        <h2>Açık görevlerin önceliği</h2>
        @foreach ($priorities as $key => $label)
            <div style="display:flex;justify-content:space-between;padding:6px 0;font-size:14px;"><span>{{ $label }}</span><b>{{ $priority[$key] ?? 0 }}</b></div>
        @endforeach
    </div>

    <div class="card">
        <h2>Proje ilerlemesi</h2>
        @forelse ($progress as $r)
            <a href="{{ route('projects.projects.show', $r['project']->id) }}" style="display:block;text-decoration:none;color:inherit;padding:8px 0;">
                <div style="display:flex;justify-content:space-between;font-size:14px;"><b>{{ $r['project']->name }}</b><span class="muted">{{ $r['done'] }} / {{ $r['total'] }} · %{{ $r['pct'] }}</span></div>
                <div class="rp-bar" style="margin-top:5px;"><i style="width:{{ $r['pct'] }}%;background:{{ $r['project']->color }}"></i></div>
            </a>
        @empty
            <div class="pj-empty">Henüz proje yok.</div>
        @endforelse
    </div>

    <div class="card" style="padding: 8px 22px;">
        <h2 style="padding-top:14px;">Geciken görevler (en eski 15)</h2>
        <table>
            <thead><tr><th>Görev</th><th>Proje</th><th>Sorumlu</th><th>Teslim</th></tr></thead>
            <tbody>
            @forelse ($overdue as $t)
                <tr>
                    <td><a href="{{ route('projects.boards.show', [$t->project_id, $t->board_id, 'gorev' => $t->id]) }}">{{ $t->title }}</a></td>
                    <td>{{ $t->project->name }}</td>
                    <td>{{ $t->assignee?->user?->name ?? $t->legacy_assignee ?? '—' }}</td>
                    <td><span class="pj-pill late">{{ $t->due_date->format('d.m.Y') }}</span></td>
                </tr>
            @empty
                <tr><td colspan="4">Geciken görev yok.</td></tr>
            @endforelse
            </tbody>
        </table>
        @if ($summary['overdue'] > 15)<div style="padding:10px 0;"><a href="{{ route('projects.search', ['durum' => 'geciken'] + ($projectId ? ['proje' => $projectId] : [])) }}">Tüm geciken görevleri gör ({{ $summary['overdue'] }})</a></div>@endif
    </div>
@endsection
