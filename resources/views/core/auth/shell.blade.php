{{-- Giriş, şifre unuttum ve şifre sıfırlama sayfaları için ortak düzen: solda karşılama paneli, sağda form --}}
@php
    $shellOrg = app(\App\Core\Tenancy\CurrentOrganization::class)->get();
    $shellColors = $shellOrg?->themeColors() ?? \App\Core\Organizations\Theme::colors(null);
    $shellLogo = $shellOrg?->logoPath() ? route('branding.logo', ['v' => $shellOrg->theme['logo_version'] ?? '1']) : null;
    $shellMode = $shellOrg?->brandDisplay() ?? 'text';
    $shellName = $shellOrg?->brandText() ?? 'Webtymize';
    $productHost = request()->attributes->get('product_host');
    if ($productHost === 'hrm') {
        $shellTitle = 'İnsan Kaynakları';
        $shellLines = ['İzin taleplerinizi ve kalan izin günlerinizi görün', 'Kişisel bilgilerinizi ve belgelerinizi tek yerden yönetin', 'Duyuruları ve bildirimleri anında takip edin'];
    } else {
        $shellTitle = 'Çalışma Alanı';
        $shellLines = ['Tek hesapla tüm ürünlerinize erişin', 'Bilgileriniz yalnızca firmanıza özeldir', 'Rolünüze göre hazırlanmış ekranlar'];
    }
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
        :root { --primary: {{ $shellColors['primary'] }}; --accent: {{ $shellColors['accent'] }}; --bg: {{ $shellColors['bg'] ?? '#F4F4F2' }}; --text: #1d1d2b; --muted: #6b6b7b; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; background: var(--bg); color: var(--text); }
        .auth { min-height: 100vh; display: grid; grid-template-columns: minmax(320px, 5fr) 6fr; }
        .auth-side { background: linear-gradient(155deg, var(--primary) 0%, var(--primary) 55%, var(--accent) 140%); color: #fff; padding: 56px 52px; display: flex; flex-direction: column; justify-content: center; gap: 28px; }
        .auth-side .logo { background: #fff; border-radius: 12px; padding: 8px 12px; height: 64px; max-width: 220px; object-fit: contain; align-self: flex-start; }
        .auth-side h2 { margin: 0; font-size: 30px; line-height: 1.25; }
        .auth-side .sub { margin: 6px 0 0; font-size: 17px; color: rgba(255,255,255,.8); }
        .auth-side ul { list-style: none; margin: 0; padding: 0; display: grid; gap: 14px; }
        .auth-side li { display: flex; gap: 12px; align-items: flex-start; font-size: 16px; color: rgba(255,255,255,.92); line-height: 1.45; }
        .auth-side li::before { content: ""; flex: 0 0 8px; height: 8px; margin-top: 8px; border-radius: 50%; background: var(--accent); box-shadow: 0 0 0 4px rgba(255,255,255,.18); }
        .auth-main { display: flex; flex-direction: column; justify-content: center; align-items: center; padding: 40px 28px; }
        .auth-main .box { width: 100%; max-width: 420px; background: #fff; border-radius: 16px; padding: 36px 34px; box-shadow: 0 8px 30px rgba(32,31,91,.08); }
        .auth-main .box .card { box-shadow: none !important; background: transparent !important; padding: 0 !important; margin: 0 !important; max-width: none !important; border-radius: 0 !important; }
        .auth-main h1 { margin: 0 0 8px; font-size: 24px; color: var(--primary); }
        .auth-main p { margin: 0; color: var(--muted); line-height: 1.6; }
        .auth-main label { display: block; font-weight: 600; margin-bottom: 6px; font-size: 14px; }
        .auth-main input[type=email], .auth-main input[type=password], .auth-main input[type=text] { width: 100%; padding: 11px 13px !important; border: 1px solid #d6d6dc !important; border-radius: 10px !important; font-size: 15px; margin-bottom: 16px !important; }
        .auth-main input:focus { outline: 2px solid var(--accent); border-color: var(--accent) !important; }
        .auth-main button[type=submit] { padding: 12px !important; border-radius: 10px !important; }
        .auth-foot { margin-top: 22px; font-size: 13px; color: var(--muted); text-align: center; }
        .auth-mobile { display: none; }
        @media (max-width: 860px) {
            .auth { grid-template-columns: 1fr; }
            .auth-side { display: none; }
            .auth-mobile { display: flex; align-items: center; gap: 10px; background: var(--primary); color: #fff; padding: 14px 20px; font-weight: 700; margin: -40px -28px 28px; width: calc(100% + 56px); }
            .auth-mobile img { height: 30px; max-width: 120px; object-fit: contain; background: #fff; border-radius: 6px; padding: 2px 4px; }
            .auth-main { justify-content: flex-start; }
        }
    </style>
</head>
<body>
    <div class="auth">
        <aside class="auth-side">
            @if ($shellLogo && $shellMode !== 'text')<img class="logo" src="{{ $shellLogo }}" alt="{{ $shellMode === 'logo' ? $shellName : '' }}">@endif
            <div>
                @if ($shellMode !== 'logo')<h2>{{ $shellName }}</h2>@endif
                <p class="sub">{{ $shellTitle }}</p>
            </div>
            <ul>@foreach ($shellLines as $line)<li>{{ $line }}</li>@endforeach</ul>
        </aside>
        <main class="auth-main">
            <div class="auth-mobile">
                @if ($shellLogo && $shellMode !== 'text')<img src="{{ $shellLogo }}" alt="">@endif
                @if ($shellMode !== 'logo'){{ $shellName }}@endif
            </div>
            <div class="box">@yield('content')</div>
            <div class="auth-foot">© {{ date('Y') }} Webtymize · Tüm hakları saklıdır.</div>
        </main>
    </div>
</body>
</html>
