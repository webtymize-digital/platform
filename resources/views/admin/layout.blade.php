<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <link rel="icon" type="image/png" href="/favicon.png">
    <link rel="shortcut icon" href="/favicon.ico">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Yönetim Paneli') · Webtymize</title>
    <style>
        :root { --primary: #201F5B; --accent: #F26228; --bg: #F4F4F2; --text: #1d1d2b; --muted: #6b6b7b; --line: #e4e4ea; --danger: #c0392b; --ok: #1e7d4f; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; background: var(--bg); color: var(--text); font-size: 15px; }
        a { color: var(--primary); }
        .top { background: var(--primary); color: #fff; padding: 0 24px; height: 56px; display: flex; align-items: center; gap: 28px; }
        .top strong { font-size: 16px; }
        .top strong span { color: var(--accent); }
        .top nav { display: flex; gap: 4px; flex: 1; }
        .top nav a { color: rgba(255,255,255,.75); text-decoration: none; padding: 8px 12px; border-radius: 8px; font-weight: 500; }
        .top nav a.active, .top nav a:hover { color: #fff; background: rgba(255,255,255,.1); }
        .top form button { background: none; border: 1px solid rgba(255,255,255,.3); color: #fff; padding: 6px 12px; border-radius: 8px; cursor: pointer; font-size: 14px; }
        .wrap { max-width: 1080px; margin: 28px auto; padding: 0 20px; }
        .head { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 18px; flex-wrap: wrap; }
        h1 { margin: 0; font-size: 22px; color: var(--primary); }
        h2 { margin: 0 0 14px; font-size: 17px; color: var(--primary); }
        .card { background: #fff; border-radius: 12px; padding: 22px; box-shadow: 0 1px 2px rgba(0,0,0,.06); margin-bottom: 18px; }
        .btn { display: inline-block; padding: 9px 16px; border-radius: 8px; border: 0; background: var(--primary); color: #fff; font-weight: 600; font-size: 14px; text-decoration: none; cursor: pointer; }
        .btn.accent { background: var(--accent); }
        .btn.ghost { background: #fff; color: var(--primary); border: 1px solid var(--line); }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 11px 10px; border-bottom: 1px solid var(--line); }
        th { font-size: 12px; text-transform: uppercase; letter-spacing: .4px; color: var(--muted); font-weight: 600; }
        tr:last-child td { border-bottom: 0; }
        .muted { color: var(--muted); }
        .pill { display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: 12px; font-weight: 600; }
        .pill.active { background: #e3f4ea; color: var(--ok); }
        .pill.suspended { background: #fbe7e5; color: var(--danger); }
        .alert { padding: 12px 14px; border-radius: 8px; margin-bottom: 18px; background: #e3f4ea; color: var(--ok); }
        label { display: block; font-weight: 600; margin-bottom: 6px; font-size: 14px; }
        .field { margin-bottom: 16px; }
        .hint { font-size: 13px; color: var(--muted); margin-top: 5px; }
        .err { font-size: 13px; color: var(--danger); margin-top: 5px; }
        input[type=text], input[type=email], input[type=password], input[type=number], input[type=search], select {
            width: 100%; padding: 10px 12px; border: 1px solid #d6d6dc; border-radius: 8px; font-size: 15px; background: #fff; }
        .row { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        .suffix { display: flex; align-items: center; }
        .suffix input { border-radius: 8px 0 0 8px; }
        .suffix span { padding: 10px 12px; background: var(--bg); border: 1px solid #d6d6dc; border-left: 0; border-radius: 0 8px 8px 0; color: var(--muted); white-space: nowrap; }
        .pager { margin-top: 14px; }
        .pager nav svg { width: 16px; }
    </style>
</head>
<body>
    @auth('admin')
        <div class="top">
            <strong>Webtymize <span>·</span> Panel</strong>
            <nav>
                <a href="{{ route('panel.organizations.index') }}" class="{{ request()->routeIs('panel.organizations.*', 'panel.subscriptions.*') ? 'active' : '' }}">Firmalar</a>
                <a href="{{ route('panel.plans.index') }}" class="{{ request()->routeIs('panel.plans.*') ? 'active' : '' }}">Paketler</a>
                <a href="{{ route('panel.products.index') }}" class="{{ request()->routeIs('panel.products.*') ? 'active' : '' }}">Ürünler</a>
                <a href="{{ route('panel.audit.index') }}" class="{{ request()->routeIs('panel.audit.*') ? 'active' : '' }}">İşlem kayıtları</a>
            </nav>
            <form method="POST" action="{{ route('panel.logout') }}">
                @csrf
                <button type="submit">Çıkış</button>
            </form>
        </div>
    @endauth
    <div class="wrap">
        @if (session('status'))
            <div class="alert">{{ session('status') }}</div>
        @endif
        @yield('content')
    </div>
</body>
</html>
