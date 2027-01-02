@extends('crm::layout')

@section('title', 'Fırsatlar')

@section('crm')
    <style>
        .cr-board { display: flex; gap: 14px; overflow-x: auto; align-items: flex-start; padding-bottom: 12px; }
        .cr-col { flex: 0 0 280px; background: #ececf3; border-radius: 14px; padding: 10px; min-height: 120px; }
        .cr-col h3 { margin: 2px 4px 10px; font-size: 14px; color: var(--primary); display: flex; justify-content: space-between; gap: 8px; }
        .cr-col.won h3 { color: var(--ok); } .cr-col.lost h3 { color: var(--danger); }
        .cr-col.over { outline: 2px dashed var(--accent); }
        .cr-card { background: #fff; border-radius: 10px; padding: 10px 12px; margin-bottom: 8px; box-shadow: 0 1px 3px rgba(20,20,43,.08); cursor: grab; font-size: 13px; }
        .cr-card.dragging { opacity: .4; }
        .cr-card a.t { font-weight: 700; color: var(--primary); text-decoration: none; display: block; margin-bottom: 4px; }
        .cr-card .m { color: var(--muted); font-size: 12px; }
    </style>
    <div class="head">
        <h1>Fırsatlar</h1>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">@include('crm::partials.io-buttons', ['entity' => 'opportunities', 'canWrite' => $canWrite]) @if ($canWrite && ! $archived)<a class="btn accent" href="{{ route('crm.opportunities.create', ['hat' => $pipeline?->id]) }}">Yeni Fırsat</a>@endif</div>
    </div>

    <form method="GET" class="cr-toolbar">
        <input type="search" name="q" value="{{ $q }}" placeholder="Fırsat ara…">
        <select name="hat" onchange="this.form.submit()">@foreach ($pipelines as $p)<option value="{{ $p->id }}" @selected($pipeline?->id === $p->id)>{{ $p->name }}</option>@endforeach</select>
        <select name="gorunum" onchange="this.form.submit()"><option value="pano" @selected($board)>Pano</option><option value="liste" @selected(! $board)>Liste</option></select>
        @if (! $board && $pipeline)
            <select name="asama" onchange="this.form.submit()"><option value="">Tüm aşamalar</option>@foreach ($pipeline->stages as $s)<option value="{{ $s->id }}" @selected((string) request('asama') === (string) $s->id)>{{ $s->name }}</option>@endforeach</select>
        @endif
        @if ($owners->isNotEmpty())
            <select name="sorumlu" onchange="this.form.submit()"><option value="">Tüm sorumlular</option>@foreach ($owners as $m)<option value="{{ $m->id }}" @selected((string) request('sorumlu') === (string) $m->id)>{{ $m->user->name }}</option>@endforeach</select>
        @endif
        <select name="arsiv" onchange="this.form.submit()"><option value="0" @selected(! $archived)>Aktif</option><option value="1" @selected($archived)>Arşiv</option></select>
        @include('crm::partials.common-filters', ['noTag' => true])
        <button class="btn ghost small" type="submit">Ara</button>
    </form>

    @if (! $pipeline)
        <div class="card cr-empty">Satış hattı bulunamadı.</div>
    @elseif ($board)
        <div class="cr-board" id="crBoard" data-csrf="{{ csrf_token() }}">
            @foreach ($pipeline->stages as $s)
                @php($list = $cards[$s->id] ?? collect())
                <div class="cr-col {{ $s->kind }}" data-stage="{{ $s->id }}">
                    <h3><span>{{ $s->name }}</span><span>{{ $list->count() }}</span></h3>
                    @foreach ($list as $o)
                        <div class="cr-card" draggable="{{ $canWrite && ! $archived ? 'true' : 'false' }}" data-id="{{ $o->id }}" data-move="{{ route('crm.opportunities.move', $o->id) }}">
                            <a class="t" href="{{ route('crm.opportunities.show', $o->id) }}">{{ $o->name }}</a>
                            <div class="m">{{ $o->amountLabel() }}@if ($o->company) · {{ $o->company->name }}@endif</div>
                            @if ($o->owner?->user)<div class="m">{{ $o->owner->user->name }}</div>@endif
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
        <script>
            (function () {
                var board = document.getElementById('crBoard'); if (!board) return;
                var dragged = null;
                board.addEventListener('dragstart', function (e) { var c = e.target.closest('.cr-card'); if (!c || c.getAttribute('draggable') !== 'true') return; dragged = c; c.classList.add('dragging'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', c.dataset.id); });
                board.addEventListener('dragend', function () { if (dragged) dragged.classList.remove('dragging'); dragged = null; board.querySelectorAll('.cr-col').forEach(function (c) { c.classList.remove('over'); }); });
                board.addEventListener('dragover', function (e) { var col = e.target.closest('.cr-col'); if (col && dragged) { e.preventDefault(); board.querySelectorAll('.cr-col').forEach(function (c) { c.classList.toggle('over', c === col); }); } });
                board.addEventListener('drop', function (e) {
                    var col = e.target.closest('.cr-col'); if (!col || !dragged) return; e.preventDefault();
                    var card = dragged, from = card.parentNode;
                    if (from === col) return;
                    col.appendChild(card);
                    var body = new URLSearchParams(); body.append('stage_id', col.dataset.stage); body.append('_token', board.dataset.csrf);
                    fetch(card.dataset.move, { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, body: body, credentials: 'same-origin' })
                        .then(function (r) { if (!r.ok) throw new Error(); })
                        .catch(function () { from.appendChild(card); alert('Fırsat taşınamadı.'); })
                        .then(function () { board.querySelectorAll('.cr-col').forEach(function (c) { c.querySelector('h3 span:last-child').textContent = c.querySelectorAll('.cr-card').length; }); });
                });
            })();
        </script>
    @else
        @if ($opportunities->isEmpty())
            <div class="card cr-empty">{{ $archived ? 'Arşivde fırsat yok.' : 'Fırsat bulunamadı.' }}</div>
        @else
            <div class="card" style="padding:0;overflow-x:auto;">
                <table class="cr-table">
                    <thead><tr><th>Fırsat</th><th>Aşama</th><th>Tutar</th><th>Şirket</th><th>Kişi</th><th>Beklenen kapanış</th><th>Sorumlu</th></tr></thead>
                    <tbody>
                    @foreach ($opportunities as $o)
                        <tr class="cr-row" data-panel="{{ route('crm.opportunities.show', [$o->id, 'panel' => 1]) }}">
                            <td><a class="cr-name" href="{{ route('crm.opportunities.show', $o->id) }}">{{ $o->name }}</a></td>
                            <td><span class="cr-pill">{{ $o->stage?->name }}</span></td><td>{{ $o->amountLabel() }}</td><td>{{ $o->company?->name }}</td>
                            <td>{{ $o->contact?->fullName() }}</td><td>{{ $o->expected_close_date?->format('d.m.Y') }}</td><td>{{ $o->owner?->user?->name }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div style="margin-top:14px;">{{ $opportunities->links() }}</div>
        @endif
    @endif
@endsection
