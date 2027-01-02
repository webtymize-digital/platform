{{-- Giriş yapılmış firma sayfaları için ortak düzen (üst menü + içerik) --}}
@php
    $currentOrg = app(\App\Core\Tenancy\CurrentOrganization::class);
    $org = $currentOrg->get();
    $me = $currentOrg->membership();
    $authUser = auth('web')->user();
    $canMembers = $authUser && \Illuminate\Support\Facades\Gate::forUser($authUser)->allows('members.view');
    $canSubscription = $authUser && \Illuminate\Support\Facades\Gate::forUser($authUser)->allows('subscription.view');
    $unread = $authUser ? \App\Core\Notifications\Models\WorkspaceNotification::forUser($authUser)->forProductHost(request()->attributes->get('product_host'))->whereNull('read_at')->count() : 0;
    $colors = $org?->themeColors() ?? \App\Core\Organizations\Theme::colors(null);
    $logoUrl = $org?->logoPath() ? route('branding.logo', ['v' => $org->theme['logo_version'] ?? '1']) : null;
    $brandMode = $org?->brandDisplay() ?? 'text';
    // Şirketin kendi ürün adresi (hrm.<alan adı>): üst çalışma alanı menüsü yerine sol menülü ürün düzeni
    $productHostKey = request()->attributes->get('product_host');
    $shellView = ['hrm' => 'hrm::shell', 'projects' => 'projects::shell', 'crm' => 'crm::shell'][$productHostKey] ?? null;
    $productShell = $shellView !== null;
    $productName = (string) (config('platform.product_names')[$productHostKey] ?? 'Webtymize');
    // Ürün adresinde sol menü + bant önce çizilir ki tarayıcı sekmesi başlığı seçili modülden üretilebilsin
    $shellHtml = $productShell
        ? view($shellView, compact('canMembers', 'authUser', 'unread', 'me', 'org', 'logoUrl', 'brandMode'))->render()
        : null;
    $docTitle = $productShell ? (app('view')->shared('hrmDocTitle') ?: $productName).' | '.$productName : null;
@endphp
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <link rel="icon" type="image/png" href="/favicon.png">
    <link rel="shortcut icon" href="/favicon.ico">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $docTitle ?? $__env->yieldContent('title', $org?->name ?? 'Webtymize') }}</title>
    <style>
        :root { --primary: {{ $colors['primary'] }}; --accent: {{ $colors['accent'] }}; --bg: {{ $colors['bg'] ?? '#F4F4F2' }}; --text: #1d1d2b; --muted: #6b6b7b; --line: #e4e4ea; --danger: #c0392b; --ok: #1e7d4f; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; background: var(--bg); color: var(--text); font-size: 15px; }
        a { color: var(--primary); }
        .top { background: var(--primary); color: #fff; padding: 0 24px; height: 56px; display: flex; align-items: center; gap: 28px; }
        .top strong { font-size: 16px; white-space: nowrap; }
        .top nav { display: flex; gap: 4px; flex: 1; }
        .top nav a { color: rgba(255,255,255,.75); text-decoration: none; padding: 8px 12px; border-radius: 8px; font-weight: 500; }
        .top nav a.active, .top nav a:hover { color: #fff; background: rgba(255,255,255,.1); }
        .top .who { display: flex; align-items: center; gap: 12px; font-size: 14px; color: rgba(255,255,255,.8); }
        .top .who button { background: none; border: 1px solid rgba(255,255,255,.3); color: #fff; padding: 6px 12px; border-radius: 8px; cursor: pointer; font-size: 14px; }
        .wrap { max-width: 1600px; margin: 28px auto; padding: 0 28px; }
        .head { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 18px; flex-wrap: wrap; }
        h1 { margin: 0; font-size: 22px; color: var(--primary); }
        h2 { margin: 0 0 14px; font-size: 17px; color: var(--primary); }
        p { line-height: 1.6; }
        .card { background: #fff; border-radius: 18px; padding: 24px; box-shadow: 0 1px 3px rgba(20,20,43,.06); margin-bottom: 20px; }
        .btn { display: inline-block; padding: 9px 16px; border-radius: 10px; border: 0; background: var(--primary); color: #fff; font-weight: 600; font-size: 14px; text-decoration: none; cursor: pointer; }
        .btn.accent { background: var(--accent); }
        .btn.ghost { background: #fff; color: var(--primary); border: 1px solid var(--line); }
        .btn.small { padding: 6px 11px; font-size: 13px; }
        .btn.danger { background: #fff; color: var(--danger); border: 1px solid #f1c7c2; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 11px 10px; border-bottom: 1px solid var(--line); vertical-align: middle; }
        th { font-size: 12px; text-transform: uppercase; letter-spacing: .5px; color: #7a7a8c; font-weight: 700; background: #f7f7fa; }
        th:first-child { border-radius: 10px 0 0 10px; } th:last-child { border-radius: 0 10px 10px 0; }
        tbody tr:hover td { background: #fafafd; }
        tr:last-child td { border-bottom: 0; }
        .muted { color: var(--muted); }
        .pill { display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: 12px; font-weight: 600; }
        .pill.active { background: #e3f4ea; color: var(--ok); }
        .pill.disabled { background: #fbe7e5; color: var(--danger); }
        .pill.role { background: rgba(32,31,91,.08); color: var(--primary); }
        .alert { padding: 12px 14px; border-radius: 8px; margin-bottom: 18px; background: #e3f4ea; color: var(--ok); }
        .alert.error { background: #fbe7e5; color: var(--danger); }
        input[type=text], input[type=email], select { padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px; font-size: 14px; background: #fff; }
        /* Giriş alanları: etiket üstte, alan altında; alanlar arası boşluk; butonlar ayrı satırda */
        form label:not(:has(> input[type=checkbox], > input[type=radio])) { display: block; margin: 0 0 18px; font-weight: 600; font-size: 13px; color: #3a3a4a; line-height: 1.4; }
        form label:not(:has(> input[type=checkbox], > input[type=radio])) > br { display: none; }
        form label > input:not([type=checkbox]):not([type=radio]):not([type=color]), form label > select, form label > textarea { display: block; margin-top: 6px; width: 100%; max-width: 560px; padding: 10px 12px; border: 1px solid #d6d6dc; border-radius: 8px; font-size: 14px; font-weight: 400; background: #fff; font-family: inherit; color: var(--text); }
        form label > input[type=file] { padding: 9px 10px; background: #fafafc; }
        form label > input:focus, form label > select:focus, form label > textarea:focus { outline: 2px solid var(--accent); outline-offset: 0; border-color: var(--accent); }
        form label > textarea { max-width: 100%; }
        form div[style*="display: flex"] > label { flex: 1 1 240px; min-width: 200px; }
        /* Tek satırlık filtre/kayıt formları: alanlar ve buton aynı çizgide */
        form[style*="display: flex"] > label { margin-bottom: 0; flex: 0 1 auto; }
        form[style*="display: flex"] > label > input:not([type=checkbox]):not([type=radio]), form[style*="display: flex"] > label > select { width: auto; min-width: 180px; height: 42px; }
        form[style*="display: flex"] > button.btn, form[style*="display: flex"] > a.btn { margin: 0; height: 42px; }
        form > button.btn:not(.small), form > a.btn:not(.small) { margin-top: 10px; margin-right: 8px; }
        form > button.btn:not(.small):first-of-type { margin-top: 14px; }
        .form-actions { display: flex; gap: 10px; align-items: center; margin-top: 22px; padding-top: 18px; border-top: 1px solid var(--line); }
        .inline { display: inline-flex; gap: 6px; align-items: center; margin: 0; }
        .pager { display: flex; align-items: center; gap: 12px; margin-top: 14px; }
        .err { font-size: 13px; color: var(--danger); margin-top: 5px; }
        .badge { display: inline-block; margin-top: 14px; padding: 4px 10px; border-radius: 999px; background: rgba(242,98,40,.12); color: var(--accent); font-size: 13px; font-weight: 600; }
    </style>
</head>
<body>
@if ($productShell)
    {!! $shellHtml !!}
@else
    <div class="top">
        <strong style="display: flex; align-items: center; gap: 10px;">
            @if ($logoUrl && $brandMode !== 'text')<img src="{{ $logoUrl }}" alt="{{ $brandMode === 'logo' ? $org?->brandText() : '' }}" style="height: 32px; max-width: 140px; object-fit: contain; background: #fff; border-radius: 6px; padding: 2px 4px;">@endif
            @if ($brandMode !== 'logo'){{ $org?->brandText() }}@endif
        </strong>
        <nav>
            <a href="{{ route('workspace.home') }}" class="{{ request()->routeIs('workspace.home') ? 'active' : '' }}">Ana Sayfa</a>
            @if ($canMembers)
                <a href="{{ route('members.index') }}" class="{{ request()->routeIs('members.*') ? 'active' : '' }}">Kullanıcılar</a>
                <a href="{{ route('settings.edit') }}" class="{{ request()->routeIs('settings.*') ? 'active' : '' }}">Ayarlar</a>
                <a href="{{ route('audit.index') }}" class="{{ request()->routeIs('audit.*') ? 'active' : '' }}">İşlem Kayıtları</a>
            @endif
            {{-- Ürün adresinde (hrm.<domain>) şirketin kendi kullanımı: müşteriye özel abonelik ve ödeme bağlantıları görünmez --}}
            @if ($canSubscription && ! request()->attributes->get('product_host'))
                <a href="{{ route('subscription.show') }}" class="{{ request()->routeIs('subscription.*') ? 'active' : '' }}">Abonelik</a>
                <a href="{{ route('billing.edit') }}" class="{{ request()->routeIs('billing.*') ? 'active' : '' }}">Ödeme</a>
            @endif
        </nav>
        @if ($authUser)
            <div class="who">
                <a href="{{ route('notifications.index') }}" title="Bildirimler" style="color: #fff; text-decoration: none; position: relative; font-size: 18px;">🔔@if ($unread)<span style="position: absolute; top: -6px; right: -10px; background: var(--accent); color: #fff; font-size: 11px; font-weight: 700; border-radius: 999px; padding: 1px 6px;">{{ $unread > 99 ? '99+' : $unread }}</span>@endif</a>
                <a href="{{ route('profile.edit') }}" style="color: rgba(255,255,255,.85); text-decoration: none;" title="Profil ve hesap">{{ $authUser->name }} · {{ $me?->roleLabel() }}</a>
                <form method="POST" action="{{ route('logout') }}" class="inline">
                    @csrf
                    <button type="submit">Çıkış</button>
                </form>
            </div>
        @endif
    </div>
    <div class="wrap">
        @if (session('status'))
            <div class="alert">{{ session('status') }}</div>
        @endif
        @yield('content')
    </div>
@endif
</body>
</html>
