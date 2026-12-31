@extends('core.app')

@php
    $productShell = request()->attributes->get('product_host') === 'projects';
@endphp

@section('content')
    <style>
        .pj-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(290px, 1fr)); gap: 16px; }
        .pj-card { background: #fff; border-radius: 16px; padding: 18px 20px; box-shadow: 0 1px 3px rgba(20,20,43,.06); border-top: 5px solid var(--pc, var(--primary)); display: block; text-decoration: none; color: inherit; }
        .pj-card:hover { box-shadow: 0 6px 18px rgba(20,20,43,.10); }
        .pj-card h3 { margin: 0 0 6px; font-size: 17px; color: var(--primary); }
        .pj-meta { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; font-size: 13px; color: var(--muted); margin-top: 8px; }
        .pj-bar { height: 8px; border-radius: 99px; background: #ececf3; overflow: hidden; margin-top: 12px; }
        .pj-bar > i { display: block; height: 100%; background: var(--accent); border-radius: 99px; }
        .pj-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 14px; margin-bottom: 20px; }
        .pj-stat { background: #fff; border-radius: 16px; padding: 16px 18px; box-shadow: 0 1px 3px rgba(20,20,43,.06); }
        .pj-stat b { display: block; font-size: 28px; color: var(--primary); line-height: 1.1; }
        .pj-stat span { font-size: 13px; color: var(--muted); }
        .pj-stat.warn b { color: var(--danger); }
        .pj-pill { display: inline-block; padding: 2px 9px; border-radius: 99px; font-size: 12px; font-weight: 600; background: rgba(32,31,91,.08); color: var(--primary); }
        .pj-pill.p-high { background: #fff1e0; color: #b45309; } .pj-pill.p-urgent { background: #fbe7e5; color: var(--danger); } .pj-pill.p-low { background: #eef3ee; color: #4b6a54; }
        .pj-pill.late { background: #fbe7e5; color: var(--danger); }
        .pj-empty { text-align: center; padding: 36px 16px; color: var(--muted); }
        .pj-empty svg { width: 40px; height: 40px; fill: none; stroke: currentColor; stroke-width: 1.5; opacity: .5; margin-bottom: 8px; }
        .pj-toolbar select, .pj-inline select { padding-right: 34px !important; }
        .pj-toolbar { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-bottom: 16px; }
        .pj-toolbar input[type=search], .pj-toolbar select { padding: 8px 11px; min-height: 40px; border: 1px solid #d6d6dc; border-radius: 8px; font-size: 14px; }
        .pj-inline { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
        .pj-inline select, .pj-inline input { padding: 7px 10px; border: 1px solid #d6d6dc; border-radius: 8px; font-size: 14px; }
        .pj-inline form, .pj-actions form { margin: 0; display: flex; }
        .pj-inline form > button.btn, .pj-inline form > a.btn, .pj-actions form > button.btn { margin: 0 !important; }
        .pj-inline .btn:not(.small), .pj-actions .btn:not(.small) { display: inline-flex; align-items: center; justify-content: center; box-sizing: border-box; min-height: 40px; line-height: 1.2; text-align: center; font-family: inherit; }
        .pj-actions { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-top: 18px; }
        .pj-colors { display: flex; gap: 8px; flex-wrap: wrap; }
        .pj-colors label { cursor: pointer; }
        .pj-colors input { position: absolute; opacity: 0; }
        .pj-colors span { display: block; width: 30px; height: 30px; border-radius: 50%; border: 3px solid #fff; box-shadow: 0 0 0 1px #d6d6dc; }
        .pj-colors input:checked + span { box-shadow: 0 0 0 3px var(--accent); }
        .pj-feed { list-style: none; margin: 0; padding: 0; }
        .pj-feed li { padding: 8px 0; border-bottom: 1px solid #f0f0f5; font-size: 14px; }
        .pj-feed li:last-child { border: 0; } .pj-feed small { color: var(--muted); display: block; }
    </style>
    @if ($productShell)
        <div class="hrm-page">
            @if (session('error'))<div class="alert" style="background:#fbe7e5;color:var(--danger);">{{ session('error') }}</div>@endif
            @yield('projects')
            <footer class="hrm-foot">
                <div>Webtymize Projects {{ \Modules\Projects\Support\Info::VERSION }}</div>
                <div>Tüm hakları saklıdır. © {{ date('Y') }} | Webtymize Digital</div>
            </footer>
        </div>
    @else
        <div class="hrm-page">@yield('projects')</div>
    @endif
@endsection
