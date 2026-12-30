@extends('projects::layout')

@section('title', 'Görev Ara')

@section('projects')
    <div class="head">
        <h1>Görev Ara</h1>
        <a class="btn" href="{{ route('projects.search', array_merge($params, ['csv' => 1])) }}">CSV olarak indir</a>
    </div>

    @if (session('status'))<div class="alert">{{ session('status') }}</div>@endif
    @if ($errors->any())
        <div class="alert" style="background:#fbe7e5;color:var(--danger);">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    @if ($saved->isNotEmpty())
        <div class="pj-inline" style="margin-bottom:12px;">
            <span class="muted" style="font-size:13px;">Kayıtlı filtreler:</span>
            @foreach ($saved as $f)
                <span class="pj-pill" style="display:inline-flex;gap:6px;align-items:center;">
                    <a href="{{ route('projects.search', $f->params) }}" style="text-decoration:none;color:inherit;">{{ $f->name }}</a>
                    <form method="POST" action="{{ route('projects.search.destroy', $f->id) }}" style="display:inline;margin:0;" onsubmit="return confirm('Bu kayıtlı filtre silinsin mi?')">@csrf @method('DELETE')<button type="submit" title="Sil" style="border:0;background:none;cursor:pointer;color:var(--muted);padding:0;">×</button></form>
                </span>
            @endforeach
        </div>
    @endif

    <form method="GET" action="{{ route('projects.search') }}" class="card">
        <div class="pj-inline" style="align-items:flex-end;">
            <label style="flex:1 1 220px;margin:0;">Ara<br><input type="search" name="q" value="{{ $params['q'] ?? '' }}" placeholder="Başlık ya da açıklama" style="width:100%;"></label>
            <label style="margin:0;">Proje<br>
                <select name="proje"><option value="">Tümü</option>@foreach ($projects as $p)<option value="{{ $p->id }}" @selected(($params['proje'] ?? '') === (string) $p->id)>{{ $p->name }}</option>@endforeach</select>
            </label>
            <label style="margin:0;">Sorumlu<br>
                <select name="kisi">
                    <option value="">Herkes</option><option value="ben" @selected(($params['kisi'] ?? '') === 'ben')>Ben</option><option value="yok" @selected(($params['kisi'] ?? '') === 'yok')>Atanmamış</option>
                    @foreach ($people as $m)<option value="{{ $m->id }}" @selected(($params['kisi'] ?? '') === (string) $m->id)>{{ $m->user->name }}</option>@endforeach
                </select>
            </label>
            <label style="margin:0;">Öncelik<br>
                <select name="oncelik"><option value="">Hepsi</option>@foreach ($priorities as $k => $l)<option value="{{ $k }}" @selected(($params['oncelik'] ?? '') === $k)>{{ $l }}</option>@endforeach</select>
            </label>
            <label style="margin:0;">Durum<br>
                <select name="durum">@foreach ($statuses as $k => $l)<option value="{{ $k }}" @selected(($params['durum'] ?? 'acik') === $k)>{{ $l }}</option>@endforeach</select>
            </label>
            <label style="margin:0;">Etiket<br><input type="text" name="etiket" value="{{ $params['etiket'] ?? '' }}" style="width:130px;"></label>
            <label style="margin:0;">Teslim (başlangıç)<br><input type="date" name="bas" value="{{ $params['bas'] ?? '' }}"></label>
            <label style="margin:0;">Teslim (bitiş)<br><input type="date" name="bit" value="{{ $params['bit'] ?? '' }}"></label>
            <button type="submit" class="btn accent">Ara</button>
            <a class="btn ghost" href="{{ route('projects.search') }}">Temizle</a>
        </div>
    </form>

    <div class="card" style="padding: 8px 22px;">
        <div class="muted" style="font-size:13px;padding:8px 0;">{{ $tasks->total() }} görev bulundu</div>
        <table>
            <thead><tr><th>Görev</th><th>Proje</th><th>Sütun</th><th>Sorumlu</th><th>Öncelik</th><th>Teslim</th></tr></thead>
            <tbody>
            @forelse ($tasks as $t)
                <tr>
                    <td><a href="{{ route('projects.boards.show', [$t->project_id, $t->board_id, 'gorev' => $t->id]) }}" @if ($t->completed_at) style="text-decoration:line-through;opacity:.7;" @endif>{{ $t->title }}</a>
                        @foreach (array_slice($t->labels ?? [], 0, 3) as $label)<span class="pj-pill" style="margin-left:4px;">{{ $label }}</span>@endforeach</td>
                    <td>{{ $t->project->name }}</td>
                    <td>{{ $t->column?->name }}</td>
                    <td>{{ $t->assignee?->user?->name ?? $t->legacy_assignee ?? '—' }}</td>
                    <td><span class="pj-pill p-{{ $t->priority }}">{{ $priorities[$t->priority] ?? $t->priority }}</span></td>
                    <td>@if ($t->due_date)<span class="{{ $t->isOverdue() ? 'pj-pill late' : '' }}">{{ $t->due_date->format('d.m.Y') }}</span>@else — @endif</td>
                </tr>
            @empty
                <tr><td colspan="6">Bu ölçütlere uyan görev yok.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="padding:10px 0;">{{ $tasks->links() }}</div>
    </div>

    @if ($params)
        <form method="POST" action="{{ route('projects.search.save') }}" class="card pj-inline">
            @csrf
            @foreach ($params as $k => $v)<input type="hidden" name="f[{{ $k }}]" value="{{ $v }}">@endforeach
            <input type="text" name="name" maxlength="80" required placeholder="Bu filtreye bir ad verin" style="min-width:240px;">
            <button type="submit" class="btn">Filtreyi kaydet</button>
        </form>
    @endif
@endsection
