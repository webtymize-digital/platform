@extends('projects::layout')

@section('title', $project->name.' · '.$board->name)

@section('projects')
    <style>
        .kb-top { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-bottom: 14px; }
        .kb-top h1 { margin: 0 12px 0 0; font-size: 20px; color: var(--primary); }
        .kb-tabs { display: flex; gap: 6px; flex-wrap: wrap; }
        .kb-tabs a { padding: 6px 12px; border-radius: 99px; background: #fff; border: 1px solid var(--line); font-size: 13px; text-decoration: none; color: var(--primary); }
        .kb-tabs a.on { background: var(--primary); color: #fff; border-color: var(--primary); }
        .kb { display: flex; gap: 14px; align-items: flex-start; overflow-x: auto; padding-bottom: 14px; -webkit-overflow-scrolling: touch; }
        .kb-col { flex: 0 0 290px; width: 290px; background: #eceef5; border-radius: 16px; padding: 12px; max-height: calc(100vh - 230px); display: flex; flex-direction: column; }
        .kb-col.over { outline: 2px dashed var(--accent); }
        .kb-col header { display: flex; align-items: center; gap: 8px; padding: 2px 4px 10px; }
        .kb-col header b { flex: 1; font-size: 14px; color: var(--primary); }
        .kb-col header .cnt { font-size: 12px; background: #fff; border-radius: 99px; padding: 1px 8px; color: var(--muted); }
        .kb-col header .cnt.full { background: #fbe7e5; color: var(--danger); font-weight: 700; }
        .kb-col header details { position: relative; }
        .kb-col header summary { cursor: pointer; list-style: none; padding: 2px 6px; border-radius: 6px; color: var(--muted); }
        .kb-col header summary::-webkit-details-marker { display: none; }
        .kb-menu { position: absolute; right: 0; top: 24px; z-index: 5; background: #fff; border-radius: 12px; box-shadow: 0 8px 28px rgba(20,20,43,.18); padding: 12px; width: 250px; }
        .kb-menu form { margin-bottom: 10px; } .kb-menu label { font-size: 12px; color: var(--muted); display: block; margin-bottom: 6px; }
        .kb-menu input[type=text], .kb-menu input[type=number], .kb-menu select { width: 100%; padding: 6px 8px; border: 1px solid #d6d6dc; border-radius: 8px; font-size: 13px; box-sizing: border-box; }
        .kb-col.collapsed { flex: 0 0 56px; width: 56px; padding: 12px 6px; }
        .kb-col.collapsed header { flex-direction: column; align-items: center; padding: 2px 0 8px; }
        .kb-col.collapsed header details { order: -1; }
        .kb-col.collapsed header b { flex: 0 1 auto; writing-mode: vertical-rl; white-space: nowrap; max-height: 55vh; overflow: hidden; text-overflow: ellipsis; }
        .kb-col.collapsed [data-list], .kb-col.collapsed .kb-add { display: none; }
        .kb-col.collapsed .kb-menu { left: 0; right: auto; }
        .kb-list { overflow-y: auto; min-height: 30px; display: flex; flex-direction: column; gap: 8px; flex: 1 1 auto; }
        .kb-card { background: #fff; border-radius: 12px; padding: 10px 12px; box-shadow: 0 1px 2px rgba(20,20,43,.08); cursor: pointer; border-left: 4px solid transparent; }
        .kb-card[draggable=true] { cursor: grab; }
        .kb-card.p-high { border-left-color: #f08c00; } .kb-card.p-urgent { border-left-color: var(--danger); } .kb-card.p-low { border-left-color: #9bb5a2; }
        .kb-card.dragging { opacity: .4; }
        .kb-card .t { font-size: 14px; font-weight: 600; line-height: 1.35; word-break: break-word; }
        .kb-card .m { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-top: 8px; font-size: 12px; color: var(--muted); }
        .kb-av { width: 22px; height: 22px; border-radius: 50%; background: var(--primary); color: #fff; font-size: 10px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; margin-left: auto; } .kb-av img { width: 100%; height: 100%; border-radius: 50%; object-fit: cover; display: block; }
        .kb-add { margin-top: 8px; width: 100%; padding: 9px 10px; border: 1px dashed #b9bccd; border-radius: 10px; background: #f8f8fc; font-size: 13px; color: var(--muted); text-align: left; cursor: pointer; font-family: inherit; }
        .kb-add:hover { background: #fff; color: var(--primary); border-color: var(--primary); }
        .kb-menu button.kb-menu-item { display: block; width: 100%; text-align: left; margin-bottom: 10px; }
        .kb-err { background: #fbe7e5; color: var(--danger); padding: 8px 12px; border-radius: 10px; margin-bottom: 10px; font-size: 14px; }
        .kb-newcol { flex: 0 0 250px; background: rgba(255,255,255,.55); border: 2px dashed #c9ccdc; border-radius: 16px; padding: 12px; }
        .kb-newcol input { width: 100%; padding: 7px 9px; border: 1px solid #d6d6dc; border-radius: 8px; margin-bottom: 8px; box-sizing: border-box; }
        .kb-bar { height: 4px; border-radius: 99px; background: #ececf3; overflow: hidden; margin-top: 8px; } .kb-bar i { display: block; height: 100%; background: var(--accent); }
        #pPanelBack { display: none; position: fixed; inset: 0; background: rgba(20,20,43,.35); z-index: 60; }
        #pPanel { position: fixed; top: 0; right: 0; height: 100%; width: min(520px, 100vw); background: #fff; z-index: 61; box-shadow: -10px 0 40px rgba(20,20,43,.2); transform: translateX(100%); transition: transform .18s; overflow-y: auto; }
        .kb-menu select { padding-right: 30px !important; }
        #pPanel.wide { width: 100vw; } #pPanel.wide .pp { max-width: 980px; margin: 0 auto; padding-top: 28px; }
        #pPanel.open { transform: none; } #pPanelBack.open { display: block; }
        #pPanel .pp { padding: 20px 22px 40px; }
        @media (max-width: 700px) { .kb-col { flex-basis: 84vw; width: 84vw; max-height: none; } }
    </style>

    @if ($errors->any())<div class="kb-err">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <div class="kb-top">
        <h1>{{ $project->name }}</h1>
        <div class="kb-tabs">
            @foreach ($boards as $b)<a href="{{ route('projects.boards.show', [$project->id, $b->id]) }}" class="{{ $b->id === $board->id ? 'on' : '' }}">{{ $b->name }}</a>@endforeach
        </div>
        <form method="GET" class="pj-inline" style="display:flex;margin-left:auto;">
            <input type="search" name="q" value="{{ $q }}" placeholder="Görev ara…">
            <label style="display:flex;gap:5px;align-items:center;font-size:13px;"><input type="checkbox" name="benim" value="1" @checked($onlyMine) onchange="this.form.submit()"> Bana atananlar</label>
            <button class="btn ghost small" type="submit">Filtrele</button>
            <a class="btn ghost small" href="{{ route('projects.projects.show', $project->id) }}">Proje Özeti</a>
        </form>
    </div>

    <div class="kb" id="kb" data-can-work="{{ $canWork ? 1 : 0 }}">
        @foreach ($columns as $col)
            @php($list = $tasksByColumn[$col->id] ?? collect())
            @php($full = $col->wip_limit !== null && $list->count() >= $col->wip_limit)
            <section class="kb-col" data-column="{{ $col->id }}">
                <header>
                    <b>{{ $col->name }}</b>
                    <span class="cnt {{ $full ? 'full' : '' }}">{{ $list->count() }}@if ($col->wip_limit !== null) / {{ $col->wip_limit }}@endif</span>
                    <details>
                        <summary title="Sütun ayarları">⋯</summary>
                        <div class="kb-menu">
                            <button type="button" class="btn ghost small kb-menu-item" data-colhide="{{ $col->id }}"><span data-hidelabel>Sütunu gizle</span></button>
                            @if ($canManage)
                                <button type="button" class="btn ghost small kb-menu-item" data-newtask="{{ $col->id }}">+ Sütuna yeni görev ekle</button>
                                <form method="POST" action="{{ route('projects.columns.update', $col->id) }}">@csrf @method('PUT')
                                    <label>Ad<input type="text" name="name" value="{{ $col->name }}" required maxlength="80"></label>
                                    <label>Görev sınırı (boş = sınırsız)<input type="number" name="wip_limit" min="1" max="999" value="{{ $col->wip_limit }}"></label>
                                        <button class="btn small" type="submit">Kaydet</button>
                                </form>
                                <div style="display:flex;gap:6px;margin-bottom:10px;">
                                    <form method="POST" action="{{ route('projects.columns.shift', $col->id) }}">@csrf<input type="hidden" name="dir" value="left"><button class="btn ghost small" type="submit">← Sola</button></form>
                                    <form method="POST" action="{{ route('projects.columns.shift', $col->id) }}">@csrf<input type="hidden" name="dir" value="right"><button class="btn ghost small" type="submit">Sağa →</button></form>
                                </div>
                                <form method="POST" action="{{ route('projects.columns.destroy', $col->id) }}" onsubmit="return confirm('Sütun silinsin mi? İçindeki görevler seçtiğiniz sütuna taşınır.')">@csrf @method('DELETE')
                                    @if ($list->count() || \Modules\Projects\Models\ProjectTask::where('column_id', $col->id)->exists())
                                        <label>Görevler şuraya taşınsın
                                            <select name="move_to" required>@foreach ($columns->where('id', '!=', $col->id) as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</select>
                                        </label>
                                    @endif
                                    <button class="btn danger small" type="submit">Sütunu Sil</button>
                                </form>
                            @endif
                        </div>
                    </details>
                </header>
                <div class="kb-list" data-list>
                    @foreach ($list as $t)
                        @php($subs = $t->subtasks)
                        <article class="kb-card p-{{ $t->priority }} " data-task="{{ $t->id }}" draggable="{{ $canWork ? 'true' : 'false' }}">
                            <div class="t">{{ $t->title }}</div>
                            <div class="m">
                                @if ($t->due_date)<span class="{{ $t->isOverdue() ? 'pj-pill late' : '' }}">{{ $t->due_date->format('d.m') }}</span>@endif
                                @if ($subs->count())<span>☑ {{ $subs->whereNotNull('done_at')->count() }}/{{ $subs->count() }}</span>@endif
                                @if ($t->comments_count)<span>💬 {{ $t->comments_count }}</span>@endif
                                @if ($t->assignee)@php($avUrl = $t->assignee->user->avatarUrl())<span class="kb-av" title="{{ $t->assignee->user->name }}">@if ($avUrl)<img src="{{ $avUrl }}" alt="{{ $t->assignee->user->name }}" loading="lazy">@else{{ collect(preg_split('/\s+/u', $t->assignee->user->name))->filter()->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->take(2)->implode('') }}@endif</span>@endif
                            </div>
                            @if ($t->labels)<div class="m" style="margin-top:6px;">@foreach (array_slice($t->labels, 0, 3) as $l)<span class="pj-pill">{{ $l }}</span>@endforeach</div>@endif
                            @if ($subs->count())<div class="kb-bar"><i style="width: {{ (int) round($subs->whereNotNull('done_at')->count() / $subs->count() * 100) }}%"></i></div>@endif
                        </article>
                    @endforeach
                </div>
                @if ($canWork)
                    <button type="button" class="kb-add" data-newtask="{{ $col->id }}">+ Görev Ekle</button>
                @endif
            </section>
        @endforeach

        @if ($canManage)
            <div class="kb-newcol">
                <form method="POST" action="{{ route('projects.columns.store', $board->id) }}">@csrf
                    <input type="text" name="name" placeholder="Yeni sütun adı" required maxlength="80">
                    <input type="number" name="wip_limit" placeholder="Görev sınırı (isteğe bağlı)" min="1" max="999">
                    <button class="btn small" type="submit">Sütun Ekle</button>
                </form>
            </div>
        @endif
    </div>

    <div id="pPanelBack"></div>
    <aside id="pPanel" aria-label="Görev ayrıntısı"><div class="pp" id="pPanelBody"></div></aside>

    <script>
    (function () {
        var kb = document.getElementById('kb'), canWork = kb.dataset.canWork === '1';
        var panel = document.getElementById('pPanel'), back = document.getElementById('pPanelBack'), body = document.getElementById('pPanelBody');
        var csrf = '{{ csrf_token() }}', showUrl = '{{ route('projects.tasks.show', 0) }}'.replace(/0$/, ''), moveUrl = '{{ route('projects.tasks.move', 0) }}'.replace(/0\/tasi$/, '');
        var dirty = false;

        var newUrl = '{{ route('projects.tasks.create', $board->id) }}';
        function show(html) { body.innerHTML = html; panel.classList.add('open'); back.classList.add('open'); bind(); }
        function openNew(colId) {
            document.querySelectorAll('.kb-col header details[open]').forEach(function (d) { d.removeAttribute('open'); });
            fetch(newUrl + '?sutun=' + encodeURIComponent(colId), { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) throw 0; return r.text(); })
                .then(function (h) { show(h); var t = body.querySelector('input[name=title]'); if (t) t.focus(); })
                .catch(function () { alert('Yeni görev formu açılamadı. Sayfayı yenileyip tekrar deneyin.'); });
        }
        function open(id) {
            fetch(showUrl + id, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) throw 0; return r.text(); })
                .then(function (h) { body.innerHTML = h; panel.classList.add('open'); back.classList.add('open'); bind(); })
                .catch(function () { location.href = showUrl + id; });
        }
        function close() {
            panel.classList.remove('open', 'wide'); back.classList.remove('open');
            if (dirty) { var u = new URL(location.href); u.searchParams.delete('gorev'); location.href = u.toString(); }
            else { var u2 = new URL(location.href); if (u2.searchParams.has('gorev')) { u2.searchParams.delete('gorev'); history.replaceState(null, '', u2.toString()); } }
        }
        function bind() {
            body.querySelectorAll('form').forEach(function (f) {
                f.addEventListener('submit', function (e) {
                    if (f.dataset.confirm && !confirm(f.dataset.confirm)) { e.preventDefault(); return; }
                    if (f.dataset.full) return; // silme gibi sayfayı yenileyen işlemler normal gönderilir
                    e.preventDefault();
                    fetch(f.action, { method: 'POST', body: new FormData(f), headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                        .then(function (r) { if (r.status === 422) return r.json().then(function (j) { throw j; }); if (!r.ok) throw 0; return r.text(); })
                        .then(function (h) { dirty = true; body.innerHTML = h; bind(); })
                        .catch(function (j) { var m = j && j.errors ? Object.values(j.errors)[0][0] : (j && j.message); alert(m || 'İşlem tamamlanamadı. Lütfen alanları kontrol edin.'); });
                });
            });
            var x = body.querySelector('[data-close]'); if (x) x.addEventListener('click', close);
            var ex = body.querySelector('[data-expand]');
            if (ex) {
                var setWide = function (on) { panel.classList.toggle('wide', on); ex.textContent = on ? 'Küçült ⤡' : 'Genişlet ⤢'; };
                setWide(panel.classList.contains('wide')); // kayıt sonrası boyut korunur; kapanınca yan panele döner
                ex.addEventListener('click', function () { setWide(!panel.classList.contains('wide')); });
            }
        }
        back.addEventListener('click', close);
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && panel.classList.contains('open')) close(); });

        kb.addEventListener('click', function (e) {
            var hide = e.target.closest('[data-colhide]');
            if (hide) {
                var hc = hide.closest('.kb-col'), on = !hc.classList.contains('collapsed'), hid = parseInt(hc.dataset.column, 10);
                var list = loadCollapsed().filter(function (x) { return x !== hid; }); if (on) list.push(hid);
                saveCollapsed(list); applyCollapsed(hc, on);
                var hd = hide.closest('details'); if (hd) hd.removeAttribute('open');
                return;
            }
            var add = e.target.closest('[data-newtask]'); if (add) { openNew(add.dataset.newtask); return; }
            var card = e.target.closest('.kb-card'); if (card) open(card.dataset.task);
        });
        // Gizlenen sütunlar bu tarayıcıda, bu pano için hatırlanır (yalnızca görünüm; sütun ve görevler silinmez)
        var colKey = 'pjCollapsed:{{ $board->id }}';
        function loadCollapsed() { try { return JSON.parse(localStorage.getItem(colKey) || '[]'); } catch (e) { return []; } }
        function saveCollapsed(a) { try { localStorage.setItem(colKey, JSON.stringify(a)); } catch (e) {} }
        function applyCollapsed(col, on) { col.classList.toggle('collapsed', on); var l = col.querySelector('[data-hidelabel]'); if (l) l.textContent = on ? 'Sütunu göster' : 'Sütunu gizle'; }
        (function () { var saved = loadCollapsed(); document.querySelectorAll('.kb-col').forEach(function (c) { applyCollapsed(c, saved.indexOf(parseInt(c.dataset.column, 10)) !== -1); }); })();
        // Sütun menüsü: menünün dışına tıklayınca ya da Esc ile kapanır
        document.addEventListener('click', function (e) {
            document.querySelectorAll('.kb-col header details[open]').forEach(function (d) { if (!d.contains(e.target)) d.removeAttribute('open'); });
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') document.querySelectorAll('.kb-col header details[open]').forEach(function (d) { d.removeAttribute('open'); });
        });

        // Sürükle-bırak (masaüstü). Dokunmatik ekranda görev panelindeki "Sütun" seçimi kullanılır.
        if (canWork) {
            var dragging = null;
            kb.addEventListener('dragstart', function (e) { var c = e.target.closest('.kb-card'); if (!c) return; dragging = c; c.classList.add('dragging'); e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', c.dataset.task); } catch (x) {} });
            kb.addEventListener('dragend', function () { if (dragging) dragging.classList.remove('dragging'); document.querySelectorAll('.kb-col.over').forEach(function (c) { c.classList.remove('over'); }); dragging = null; });
            kb.addEventListener('dragover', function (e) {
                var col = e.target.closest('.kb-col'); if (!col || !dragging || col.classList.contains('collapsed')) return;
                e.preventDefault(); document.querySelectorAll('.kb-col.over').forEach(function (c) { if (c !== col) c.classList.remove('over'); }); col.classList.add('over');
                var list = col.querySelector('[data-list]'), after = null;
                Array.prototype.some.call(list.querySelectorAll('.kb-card:not(.dragging)'), function (c) { var r = c.getBoundingClientRect(); if (e.clientY < r.top + r.height / 2) { after = c; return true; } });
                after ? list.insertBefore(dragging, after) : list.appendChild(dragging);
            });
            kb.addEventListener('drop', function (e) {
                var col = e.target.closest('.kb-col'); if (!col || !dragging || col.classList.contains('collapsed')) return; e.preventDefault();
                var next = dragging.nextElementSibling, fd = new FormData();
                fd.append('column_id', col.dataset.column); if (next && next.dataset.task) fd.append('before_id', next.dataset.task);
                fetch(moveUrl + dragging.dataset.task + '/tasi', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, credentials: 'same-origin' })
                    .then(function (r) { return r.json().then(function (j) { return [r.ok, j]; }); })
                    .then(function (res) { if (!res[0]) { alert(res[1].message || 'Görev taşınamadı.'); } location.reload(); })
                    .catch(function () { location.reload(); });
            });
        }

        @if ($openTask) open({{ $openTask }}); @endif
    })();
    </script>
@endsection
