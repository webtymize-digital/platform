@php
    $layoutOrg = app(\App\Core\Tenancy\CurrentOrganization::class)->get();
    $layoutColors = $layoutOrg?->themeColors() ?? \App\Core\Organizations\Theme::colors(null);
    $layoutLogo = $layoutOrg?->logoPath() ? route('branding.logo', ['v' => $layoutOrg->theme['logo_version'] ?? '1']) : null;
@endphp
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <link rel="icon" type="image/png" href="/favicon.png">
    <link rel="shortcut icon" href="/favicon.ico">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Webtymize')</title>
    <style>
        :root { --primary: {{ $layoutColors['primary'] }}; --accent: {{ $layoutColors['accent'] }}; --bg: {{ $layoutColors['bg'] ?? '#F4F4F2' }}; --text: #1d1d2b; --muted: #6b6b7b; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; background: var(--bg); color: var(--text); }
        .top { background: var(--primary); color: #fff; padding: 14px 24px; display: flex; align-items: center; justify-content: space-between; }
        .top strong { font-size: 16px; letter-spacing: .2px; }
        .wrap { max-width: 960px; margin: 32px auto; padding: 0 20px; }
        .card { background: #fff; border-radius: 12px; padding: 24px; box-shadow: 0 1px 2px rgba(0,0,0,.06); }
        h1 { margin: 0 0 8px; font-size: 22px; color: var(--primary); }
        p { margin: 0; color: var(--muted); line-height: 1.6; }
        .badge { display: inline-block; margin-top: 14px; padding: 4px 10px; border-radius: 999px; background: rgba(242,98,40,.12); color: var(--accent); font-size: 13px; font-weight: 600; }
    </style>
</head>
<body>
    <div class="top">
        <strong style="display: flex; align-items: center; gap: 10px;">
            @if ($layoutLogo)<img src="{{ $layoutLogo }}" alt="" style="height: 32px; max-width: 140px; object-fit: contain; background: #fff; border-radius: 6px; padding: 2px 4px;">@endif
            @yield('brand', 'Webtymize')
        </strong>
    </div>
    <div class="wrap">@yield('content')</div>
</body>
</html>
