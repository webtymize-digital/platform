@extends('core.app')

@php
    $productShell = request()->attributes->get('product_host') === 'crm';
@endphp

@section('content')
    <style>
        .cr-cols { display: grid; grid-template-columns: 1fr 1fr; gap: 0 16px; } @media (max-width: 800px) { .cr-cols { grid-template-columns: 1fr; } }
        .cr-toolbar { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-bottom: 16px; }
        .cr-toolbar input[type=search], .cr-toolbar input[type=text], .cr-toolbar select { padding: 8px 11px; min-height: 40px; border: 1px solid #d6d6dc; border-radius: 8px; font-size: 14px; }
        .cr-toolbar select { padding-right: 34px; }
        .cr-table { width: 100%; border-collapse: collapse; background: #fff; }
        .cr-table th { text-align: left; font-size: 12px; color: var(--muted); text-transform: uppercase; letter-spacing: .03em; padding: 10px 12px; border-bottom: 1px solid #ececf3; }
        .cr-table td { padding: 11px 12px; border-bottom: 1px solid #f0f0f5; font-size: 14px; vertical-align: middle; }
        .cr-table tr.cr-row { cursor: pointer; } .cr-table tr.cr-row:hover td { background: #f7f7fb; }
        .cr-name { font-weight: 600; color: var(--primary); }
        .cr-pill { display: inline-block; padding: 2px 9px; border-radius: 99px; font-size: 12px; font-weight: 600; background: rgba(32,31,91,.08); color: var(--primary); margin: 0 4px 2px 0; }
        .cr-pill.off { background: #eee; color: #777; }
        .cr-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 14px; margin-bottom: 20px; }
        .cr-stat { background: #fff; border-radius: 16px; padding: 16px 18px; box-shadow: 0 1px 3px rgba(20,20,43,.06); }
        .cr-stat b { display: block; font-size: 28px; color: var(--primary); line-height: 1.1; } .cr-stat span { font-size: 13px; color: var(--muted); }
        .cr-empty { text-align: center; padding: 36px 16px; color: var(--muted); }
        .cr-actions { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-top: 18px; }
        .cr-actions form { margin: 0; display: flex; } .cr-actions form > button.btn { margin: 0 !important; }
        .cr-actions .btn { display: inline-flex; align-items: center; justify-content: center; box-sizing: border-box; min-height: 40px; line-height: 1.2; text-decoration: none; }
        .cr-dl { display: grid; grid-template-columns: 150px 1fr; gap: 8px 16px; font-size: 14px; margin: 0; }
        .cr-dl dt { color: var(--muted); } .cr-dl dd { margin: 0; word-break: break-word; }
        .cr-form label { display: block; margin-top: 12px; font-size: 14px; }
        .cr-form input[type=text], .cr-form input[type=email], .cr-form select, .cr-form textarea { width: 100%; box-sizing: border-box; padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px; font-size: 14px; margin-top: 4px; }
        .cr-grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 0 16px; } @media (max-width: 700px) { .cr-grid2 { grid-template-columns: 1fr; } }
        .cr-mask { position: fixed; inset: 0; background: rgba(20,20,43,.35); z-index: 90; display: none; }
        .cr-drawer { position: fixed; top: 0; right: 0; bottom: 0; width: min(460px, 100vw); background: #fff; z-index: 91; box-shadow: -8px 0 30px rgba(20,20,43,.18); transform: translateX(100%); transition: transform .2s; display: flex; flex-direction: column; }
        .cr-drawer.wide { width: min(860px, 100vw); }
        .cr-drawer.open { transform: none; } .cr-mask.open { display: block; }
        .cr-drawer-head { display: flex; justify-content: flex-end; gap: 8px; padding: 10px 14px; border-bottom: 1px solid #ececf3; }
        .cr-drawer-head button { border: 1px solid #d6d6dc; background: #fff; border-radius: 8px; padding: 6px 12px; cursor: pointer; font-size: 13px; }
        .cr-drawer-body { padding: 18px 20px; overflow: auto; flex: 1; }
    </style>
    @if ($productShell)
        <div class="hrm-page">
            @if (session('status'))<div class="alert">{{ session('status') }}</div>@endif
            @if (session('error'))<div class="alert" style="background:#fbe7e5;color:var(--danger);">{{ session('error') }}</div>@endif
            @yield('crm')
            <footer class="hrm-foot">
                <div>Webtymize CRM {{ \Modules\Crm\Support\Info::VERSION }}</div>
                <div>Tüm hakları saklıdır. © {{ date('Y') }} | Webtymize Digital</div>
            </footer>
        </div>
    @else
        <div class="hrm-page">@yield('crm')</div>
    @endif
    <div class="cr-mask" id="crMask"></div>
    <aside class="cr-drawer" id="crDrawer" aria-hidden="true">
        <div class="cr-drawer-head"><button type="button" id="crWide">Genişlet</button><button type="button" id="crClose">Kapat</button></div>
        <div class="cr-drawer-body" id="crBody"></div>
    </aside>
    <script>
        (function () {
            var drawer = document.getElementById('crDrawer'), mask = document.getElementById('crMask'), body = document.getElementById('crBody');
            function close() { drawer.classList.remove('open'); mask.classList.remove('open'); drawer.setAttribute('aria-hidden', 'true'); }
            document.getElementById('crClose').addEventListener('click', close);
            mask.addEventListener('click', close);
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
            document.getElementById('crWide').addEventListener('click', function () { drawer.classList.toggle('wide'); this.textContent = drawer.classList.contains('wide') ? 'Daralt' : 'Genişlet'; });
            document.querySelectorAll('tr[data-panel]').forEach(function (row) {
                row.addEventListener('click', function (e) {
                    if (e.target.closest('a, button, form')) return;
                    body.innerHTML = '<div class="muted">Yükleniyor…</div>';
                    drawer.classList.add('open'); mask.classList.add('open'); drawer.setAttribute('aria-hidden', 'false');
                    fetch(row.dataset.panel, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                        .then(function (r) { if (!r.ok) throw new Error(); return r.text(); })
                        .then(function (html) { body.innerHTML = html; })
                        .catch(function () { body.innerHTML = '<div class="muted">Kayıt açılamadı.</div>'; });
                });
            });
        })();
    </script>
@endsection
