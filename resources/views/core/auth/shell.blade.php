{{-- Giriş, şifre unuttum ve şifre sıfırlama sayfaları için ortak düzen: solda karşılama paneli, sağda form --}}
@php
    $shellOrg = app(\App\Core\Tenancy\CurrentOrganization::class)->get();
    $shellColors = $shellOrg?->themeColors() ?? \App\Core\Organizations\Theme::colors(null);
    $shellLogo = $shellOrg?->logoPath() ? route('branding.logo', ['v' => $shellOrg->theme['logo_version'] ?? '1']) : null;
    $shellMode = $shellOrg?->brandDisplay() ?? 'text';
    $shellName = $shellOrg?->brandText() ?? 'Webtymize';
    $productHost = request()->attributes->get('product_host');
    $isProductHost = in_array($productHost, ['hrm', 'projects', 'crm'], true);
    $productName = (string) (config('platform.product_names')[$productHost] ?? '');
    $icons = [
        'calendar' => '<rect x="3" y="4" width="18" height="17" rx="3"/><path d="M8 2v4M16 2v4M3 10h18"/>',
        'file' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
        'bell' => '<path d="M18 8a6 6 0 1 0-12 0c0 7-3 8-3 8h18s-3-1-3-8"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/>',
        'shield' => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
    ];
    if ($productHost === 'hrm') {
        $shellTitle = 'İnsan Kaynakları';
        $shellSub = 'Tüm insan kaynakları süreçlerini tek yerden yönetin.';
        $shellCards = [
            ['calendar', 'İzin ve Devamsızlık', 'İzin taleplerinizi oluşturun ve kalan izin günlerinizi görüntüleyin.'],
            ['file', 'Bilgiler ve Belgeler', 'Kişisel bilgilerinizi ve belgelerinizi güvenle yönetin.'],
            ['bell', 'Duyurular ve Bildirimler', 'Güncel duyuruları ve onay bildirimlerini anında takip edin.'],
        ];
    } elseif ($productHost === 'projects') {
        $shellTitle = 'Proje Yönetimi';
        $shellSub = 'Projelerinizi, görevlerinizi ve ekip çalışmanızı tek yerden yönetin.';
        $shellCards = [
            ['grid', 'Kanban Panoları', 'Görevleri sürükleyip bırakarak iş akışınızı görsel olarak takip edin.'],
            ['user', 'Ekip ve Görevler', 'Görevleri ekip üyelerine atayın, yorum ve alt görevlerle ilerleyin.'],
            ['bell', 'Bildirimler', 'Atanan görevleri ve gelişmeleri anında takip edin.'],
        ];
    } elseif ($productHost === 'crm') {
        $shellTitle = 'Müşteri İlişkileri';
        $shellSub = 'Müşterilerinizi, potansiyellerinizi ve satış fırsatlarınızı tek yerden yönetin.';
        $shellCards = [
            ['user', 'Şirketler ve Kişiler', 'Müşteri bilgilerini ve iletişim geçmişini düzenli tutun.'],
            ['grid', 'Satış Fırsatları', 'Fırsatları aşamalar arasında taşıyarak satış sürecinizi takip edin.'],
            ['bell', 'Görevler ve Bildirimler', 'Takip etmeniz gereken işleri ve hatırlatmaları kaçırmayın.'],
        ];
    } else {
        $shellTitle = 'Çalışma Alanı';
        $shellSub = 'Tüm ürünlerinize ve ekibinize tek hesapla erişin.';
        $shellCards = [
            ['grid', 'Tüm Ürünleriniz', 'Aboneliğinizdeki ürünlere tek hesapla erişin.'],
            ['shield', 'Firmanıza Özel Veri', 'Bilgileriniz yalnızca firmanızla sınırlı ve korumalıdır.'],
            ['user', 'Rolünüze Göre Ekranlar', 'Yetkinize uygun ekranları ve işlemleri görün.'],
        ];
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
        :root { --primary: {{ $shellColors['primary'] }}; --accent: {{ $shellColors['accent'] }}; --bg: #fff; --text: #1d1d2b; --muted: #6b6b7b; --line: #e6e6ec; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Inter, system-ui, -apple-system, "Segoe UI", sans-serif; background: #fff; color: var(--text); }
        .auth { min-height: 100vh; display: grid; grid-template-columns: minmax(340px, 1fr) 1fr; }

        /* Sol panel */
        .auth-side { position: relative; overflow: hidden; color: #fff; padding: 56px 8% 48px; display: flex; flex-direction: column; justify-content: center; gap: 26px;
            background:
                radial-gradient(circle at 85% 12%, color-mix(in srgb, var(--accent) 38%, transparent) 0, transparent 38%),
                radial-gradient(rgba(255,255,255,.07) 1px, transparent 1px) 0 0 / 22px 22px,
                linear-gradient(160deg, color-mix(in srgb, var(--primary) 70%, #000) 0%, var(--primary) 55%, color-mix(in srgb, var(--primary) 70%, #fff) 130%); }
        .auth-side .logo-tile { width: 116px; height: 116px; border-radius: 28px; background: #fff; display: flex; align-items: center; justify-content: center; box-shadow: 0 12px 34px rgba(0,0,0,.25); overflow: hidden; flex: none; }
        .auth-side .logo-tile img { max-width: 78%; max-height: 78%; object-fit: contain; }
        .auth-side .logo-tile span { font-size: 52px; font-weight: 800; color: var(--primary); line-height: 1; }
        .auth-side h2 { margin: 0; font-size: clamp(32px, 3.6vw, 50px); line-height: 1.08; letter-spacing: -1.2px; font-weight: 800; }
        .auth-side .sub { margin: 0; font-size: 17px; line-height: 1.7; color: rgba(255,255,255,.78); max-width: 520px; }
        .auth-cards { display: grid; gap: 14px; margin-top: 8px; max-width: 640px; }
        .auth-card { display: flex; gap: 16px; align-items: center; padding: 16px 18px; border-radius: 16px; background: rgba(255,255,255,.09); border: 1px solid rgba(255,255,255,.14); backdrop-filter: blur(4px); }
        .auth-card .ico { flex: 0 0 46px; height: 46px; border-radius: 12px; background: rgba(255,255,255,.14); display: flex; align-items: center; justify-content: center; color: color-mix(in srgb, var(--accent) 55%, #fff); }
        .auth-card svg { width: 22px; height: 22px; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
        .auth-card strong { display: block; font-size: 16px; margin-bottom: 2px; }
        .auth-card small { display: block; font-size: 14px; line-height: 1.45; color: rgba(255,255,255,.72); }

        /* Sağ panel */
        .auth-main { display: flex; flex-direction: column; justify-content: center; align-items: center; padding: 40px 28px; background: #fff; }
        .auth-main .box { width: 100%; max-width: 520px; }
        .auth-main .box .card { box-shadow: none !important; background: transparent !important; padding: 0 !important; margin: 0 !important; max-width: none !important; border-radius: 0 !important; }
        .auth-main h1 { margin: 0 0 10px; font-size: 32px; letter-spacing: -.8px; font-weight: 800; color: var(--primary); }
        .auth-main p { margin: 0; color: var(--muted); line-height: 1.6; font-size: 16px; }
        .auth-main label { display: block; font-weight: 600; margin: 0 0 8px; font-size: 15px; color: var(--text); }
        .auth-main input[type=email], .auth-main input[type=password], .auth-main input[type=text] { width: 100%; height: 56px; padding: 0 18px !important; border: 1px solid var(--line) !important; border-radius: 14px !important; font-size: 16px; margin-bottom: 20px !important; background: #fff; font-family: inherit; }
        .auth-main input::placeholder { color: #b9bccb; }
        .auth-main input:focus { outline: 3px solid color-mix(in srgb, var(--accent) 25%, transparent); border-color: var(--accent) !important; }
        .auth-main button[type=submit] { width: 100%; height: 56px; padding: 0 !important; border: 0 !important; border-radius: 14px !important; font-size: 17px !important; font-weight: 700 !important; color: #fff !important; cursor: pointer;
            background: linear-gradient(180deg, var(--accent), color-mix(in srgb, var(--accent) 82%, #000)) !important; box-shadow: 0 6px 16px color-mix(in srgb, var(--accent) 35%, transparent); font-family: inherit; }
        .auth-main button[type=submit]:hover { filter: brightness(1.05); }
        .auth-main .auth-links { text-align: center; margin-top: 26px; }
        .auth-main .box a { color: var(--text) !important; font-weight: 600; text-decoration: underline; text-underline-offset: 3px; }
        .pw { position: relative; }
        .pw button.eye { position: absolute; right: 12px; top: 10px; width: 36px; height: 36px; border: 0; background: transparent; cursor: pointer; color: var(--muted); display: flex; align-items: center; justify-content: center; }
        .pw button.eye svg { width: 22px; height: 22px; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
        .auth-foot { width: 100%; max-width: 520px; margin-top: 34px; padding-top: 22px; border-top: 1px solid var(--line); font-size: 14px; color: var(--muted); text-align: center; }
        .auth-mobile { display: none; }
        @media (max-width: 900px) {
            .auth { grid-template-columns: 1fr; }
            .auth-side { display: none; }
            .auth-mobile { display: flex; align-items: center; gap: 12px; background: var(--primary); color: #fff; padding: 16px 22px; font-weight: 700; margin: -40px -28px 32px; width: calc(100% + 56px); }
            .auth-mobile img { height: 32px; max-width: 120px; object-fit: contain; background: #fff; border-radius: 8px; padding: 3px 5px; }
            .auth-main { justify-content: flex-start; }
            .auth-main h1 { font-size: 26px; }
        }
    </style>
</head>
<body>
    <div class="auth">
        <aside class="auth-side">
            <div class="logo-tile">
                @if ($isProductHost)<img src="{{ asset('img/webtymize-digital-w.png') }}" alt="Webtymize" style="max-width: 72%; max-height: 72%;">
                @elseif ($shellLogo && $shellMode !== 'text')<img src="{{ $shellLogo }}" alt="{{ $shellMode === 'logo' ? $shellName : '' }}">@else<span>{{ mb_strtoupper(mb_substr($shellName, 0, 1)) }}</span>@endif
            </div>
                <div>
                @if ($isProductHost)
                    <h2>{{ $productName }}</h2>
                @else
                    <h2>@if ($shellMode !== 'logo'){{ $shellName }}<br>@endif{{ $shellTitle }}</h2>
                @endif
            </div>
            <p class="sub">{{ $shellSub }}</p>
            <div class="auth-cards">
                @foreach ($shellCards as [$icon, $cardTitle, $cardText])
                    <div class="auth-card">
                        <div class="ico"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons[$icon] !!}</svg></div>
                        <div><strong>{{ $cardTitle }}</strong><small>{{ $cardText }}</small></div>
                    </div>
                @endforeach
            </div>
        </aside>
        <main class="auth-main">
            <div class="auth-mobile">
                @if ($shellLogo && $shellMode !== 'text')<img src="{{ $shellLogo }}" alt="">@endif
                @if ($shellMode !== 'logo'){{ $shellName }}@endif
            </div>
            <div class="box">@yield('content')</div>
            <div class="auth-foot">
                @if ($isProductHost)
                    {{ $productName }} {{ ['projects' => \Modules\Projects\Support\Info::VERSION, 'crm' => \Modules\Crm\Support\Info::VERSION][$productHost] ?? \Modules\Hrm\Support\Catalog::VERSION }}<br>Tüm hakları saklıdır. © {{ date('Y') }} | Webtymize Digital
                @else
                    © {{ date('Y') }} Webtymize. Tüm hakları saklıdır.
                @endif
            </div>
        </main>
    </div>
    <script>
        document.querySelectorAll('.auth-main input[type=password]').forEach(function (input) {
            var wrap = document.createElement('div'); wrap.className = 'pw';
            input.parentNode.insertBefore(wrap, input); wrap.appendChild(input);
            var b = document.createElement('button'); b.type = 'button'; b.className = 'eye'; b.setAttribute('aria-label', 'Şifreyi göster veya gizle');
            // Şifre gizliyken açık göz (göstermek için tıkla), görünürken çizgili göz (gizlemek için tıkla)
            var open = '<svg viewBox="0 0 24 24"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
            var slashed = '<svg viewBox="0 0 24 24"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/><path d="M4 4l16 16"/></svg>';
            b.innerHTML = open;
            b.addEventListener('click', function () {
                var hidden = input.type === 'password';
                input.type = hidden ? 'text' : 'password';
                b.innerHTML = hidden ? slashed : open;
            });
            wrap.appendChild(b);
        });
    </script>
</body>
</html>
