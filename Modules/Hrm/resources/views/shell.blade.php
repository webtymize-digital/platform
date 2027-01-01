{{-- Şirketin kendi ürün adresi (hrm.<alan adı>) düzeni: logolu, daralıp genişleyen sol menü + sayfa başlık bandı.
     Çalışma alanı üst menüsü bu adreste yoktur; Kullanıcılar, Ayarlar ve İşlem Kayıtları sol menüde "Yönetim" altındadır. --}}
@php
    $sAccess = app(\Modules\Hrm\Support\HrmAccess::class);
    $sModules = \Modules\Hrm\Support\Catalog::modules();
    $sVisible = array_values(array_diff($sAccess->visibleModules(), ['surecler', 'belge']));
    $sSvg = fn (string $d) => '<svg viewBox="0 0 24 24" aria-hidden="true">'.$d.'</svg>';
    $sIcons = [
        'home' => '<path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8"/><path d="M3 10a2 2 0 0 1 .709-1.528l7-6a2 2 0 0 1 2.582 0l7 6A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
        'personel' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><path d="M16 3.128a4 4 0 0 1 0 7.744"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><circle cx="9" cy="7" r="4"/>',
        'organizasyon' => '<rect x="16" y="16" width="6" height="6" rx="1"/><rect x="2" y="16" width="6" height="6" rx="1"/><rect x="9" y="2" width="6" height="6" rx="1"/><path d="M5 16v-3a1 1 0 0 1 1-1h12a1 1 0 0 1 1 1v3"/><path d="M12 12V8"/>',
        'self_servis' => '<path d="M17.925 20.056a6 6 0 0 0-11.851.001"/><circle cx="12" cy="11" r="4"/><circle cx="12" cy="12" r="10"/>',
        'izin' => '<path d="M8 2v3"/><path d="M16 2v3"/><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="m9 15 2 2 4-4"/>',
        'devam' => '<line x1="10" x2="14" y1="2" y2="2"/><line x1="12" x2="15" y1="14" y2="11"/><circle cx="12" cy="14" r="8"/>',
        'ise_alim' => '<circle cx="10" cy="7" r="4"/><path d="M10.3 15H7a4 4 0 0 0-4 4v2"/><circle cx="17" cy="17" r="3"/><path d="m21 21-1.9-1.9"/>',
        'performans' => '<path d="M13 17V9"/><path d="M18 17V5"/><path d="M3 3v16a2 2 0 0 0 2 2h16"/><path d="M8 17v-3"/>',
        'egitim' => '<path d="M21.42 10.922a1 1 0 0 0-.019-1.838L12.83 5.18a2 2 0 0 0-1.66 0L2.6 9.08a1 1 0 0 0 0 1.832l8.57 3.908a2 2 0 0 0 1.66 0z"/><path d="M22 10v6"/><path d="M6 12.5V16a6 3 0 0 0 12 0v-3.5"/>',
        'belge' => '<path d="M6 22a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h8a2.4 2.4 0 0 1 1.704.706l3.588 3.588A2.4 2.4 0 0 1 20 8v12a2 2 0 0 1-2 2z"/><path d="M14 2v5a1 1 0 0 0 1 1h5"/><path d="M10 9H8"/><path d="M16 13H8"/><path d="M16 17H8"/>',
        'ucret' => '<rect width="20" height="12" x="2" y="6" rx="2"/><circle cx="12" cy="12" r="2"/><path d="M6 12h.01M18 12h.01"/>',
        'rapor' => '<path d="M21 12c.552 0 1.005-.449.95-.998a10 10 0 0 0-8.953-8.951c-.55-.055-.998.398-.998.95v8a1 1 0 0 0 1 1z"/><path d="M21.21 15.89A10 10 0 1 1 8 2.83"/>',
        'bildirim' => '<path d="M11 6a13 13 0 0 0 8.4-2.8A1 1 0 0 1 21 4v12a1 1 0 0 1-1.6.8A13 13 0 0 0 11 14H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2z"/><path d="M6 14a12 12 0 0 0 2.4 7.2 2 2 0 0 0 3.2-2.4A8 8 0 0 1 10 14"/><path d="M8 6v8"/>',
        'entegrasyon' => '<path d="M6.3 20.3a2.4 2.4 0 0 0 3.4 0L12 18l-6-6-2.3 2.3a2.4 2.4 0 0 0 0 3.4Z"/><path d="m2 22 3-3"/><path d="M7.5 13.5 10 11"/><path d="M10.5 16.5 13 14"/><path d="m18 3-4 4h6l-4 4"/>',
        'hakkinda' => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
        'kullanicilar' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" x2="19" y1="8" y2="14"/><line x1="22" x2="16" y1="11" y2="11"/>',
        'ayarlar' => '<path d="M9.671 4.136a2.34 2.34 0 0 1 4.659 0 2.34 2.34 0 0 0 3.319 1.915 2.34 2.34 0 0 1 2.33 4.033 2.34 2.34 0 0 0 0 3.831 2.34 2.34 0 0 1-2.33 4.033 2.34 2.34 0 0 0-3.319 1.915 2.34 2.34 0 0 1-4.659 0 2.34 2.34 0 0 0-3.32-1.915 2.34 2.34 0 0 1-2.33-4.033 2.34 2.34 0 0 0 0-3.831A2.34 2.34 0 0 1 6.35 6.051a2.34 2.34 0 0 0 3.319-1.915"/><circle cx="12" cy="12" r="3"/>',
        'kayitlar' => '<path d="M15 12h-5"/><path d="M15 8h-5"/><path d="M19 17V5a2 2 0 0 0-2-2H4"/><path d="M8 21h12a2 2 0 0 0 2-2v-1a1 1 0 0 0-1-1H11a1 1 0 0 0-1 1v1a2 2 0 1 1-4 0V5a2 2 0 1 0-4 0v2a1 1 0 0 0 1 1h3"/>',
        'roller' => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
        'bell' => '<path d="M10.268 21a2 2 0 0 0 3.464 0"/><path d="M3.262 15.326A1 1 0 0 0 4 17h16a1 1 0 0 0 .74-1.673C19.41 13.956 18 12.499 18 8A6 6 0 0 0 6 8c0 4.499-1.411 5.956-2.738 7.326"/>',
    ];

    $sGroups = [
        'Çalışanlar' => ['personel', 'organizasyon', 'self_servis'],
        'Zaman ve İzin' => ['izin', 'devam'],
        'Gelişim' => ['ise_alim', 'performans', 'egitim'],
        'Belgeler ve Ücret' => ['ucret'],
        'Raporlama ve İletişim' => ['rapor', 'bildirim', 'entegrasyon'],
    ];
    $sGrouped = array_merge(...array_values($sGroups));

    // Menü rozetleri: ['modül_anahtarı' => ['Yeni', '']] ya da ['Beta', 'beta']. Şimdilik rozetli menü yok; gerektiğinde buraya eklenir.
    $sBadges = [];
    try {
        if ($authUser && in_array('performans', $sVisible, true)) {
            $sPendingOwn = app(\Modules\Hrm\Support\EmployeeAccess::class)->own();
            $sPendingReviews = $sPendingOwn ? \Modules\Hrm\Models\HrmReview::pendingCountFor($sPendingOwn->id) : 0;
            if ($sPendingReviews > 0) {
                $sBadges['performans'] = [$sPendingReviews, ''];
            }
        }
    } catch (\Throwable $e) {
        report($e);
    }

    $sItem = fn (string $label, string $url, string $icon, bool $active) => compact('label', 'url', 'icon', 'active');
    $sMenu = [];
    $sMenu[''] = [$sItem('Ana Sayfa', route('hrm.home'), 'home', request()->routeIs('hrm.home'))];
    foreach ($sGroups as $groupName => $keys) {
        foreach (array_values(array_intersect($keys, $sVisible)) as $m) {
            $url = \Illuminate\Support\Facades\Route::has("hrm.$m.overview") ? route("hrm.$m.overview")
                : ($sModules[$m]['ready'] ? route("hrm.$m.index") : route('hrm.module', ['module' => $m]));
            $active = request()->routeIs("hrm.$m.*") || (request()->routeIs('hrm.module') && request()->route('module') === $m);
            $sMenu[$groupName][] = $sItem($sModules[$m]['name'], $url, $m, $active);
        }
    }
    foreach (array_values(array_diff($sVisible, $sGrouped)) as $m) {
        $url = \Illuminate\Support\Facades\Route::has("hrm.$m.overview") ? route("hrm.$m.overview")
            : ($sModules[$m]['ready'] ? route("hrm.$m.index") : route('hrm.module', ['module' => $m]));
        $sMenu['Diğer'][] = $sItem($sModules[$m]['name'], $url, $m, request()->routeIs("hrm.$m.*"));
    }

    $sCanSettings = $sAccess->can('ayarlar.manage');
    $sCanRoles = $sAccess->can('roller.manage');
    if ($canMembers) {
        $sMenu['Yönetim'][] = $sItem('Kullanıcılar', route('members.index'), 'kullanicilar', request()->routeIs('members.*'));
        $sMenu['Yönetim'][] = $sItem('Ayarlar', route('settings.edit'), 'ayarlar', request()->routeIs('settings.*'));
        $sMenu['Yönetim'][] = $sItem('İşlem Kayıtları', route('audit.index'), 'kayitlar', request()->routeIs('audit.*'));
    }
    if ($sCanSettings) {
        $sMenu['Yönetim'][] = $sItem('Modül Ayarları', route('hrm.settings.edit'), 'ayarlar', request()->routeIs('hrm.settings.*'));
    }
    if ($sCanRoles) {
        $sMenu['Yönetim'][] = $sItem('Roller ve Yetkiler', route('hrm.roles.index'), 'roller', request()->routeIs('hrm.roles.*'));
    }
    $sMenu['Ürün'][] = $sItem('Hakkında', route('hrm.about'), 'hakkinda', request()->routeIs('hrm.about'));

    // Sayfa başlığı her zaman soldaki seçili menünün adıdır; menüde olmayan sayfalar için kısa bir karşılık
    $bandTitle = null;
    $bandUrl = null;
    foreach ($sMenu as $items) {
        foreach ($items as $it) {
            if ($it['active']) { $bandTitle = $it['label']; $bandUrl = $it['url']; }
        }
    }
    $bandTitle ??= request()->routeIs('profile.*') ? 'Profil ve Hesap'
        : (request()->routeIs('notifications.*') ? 'Bildirimler'
        : trim(explode('·', $__env->yieldContent('title', 'Webtymize HRM'))[0]));

    view()->share('hrmDocTitle', $bandTitle);

    $sInitials = collect(preg_split('/\s+/u', trim((string) $authUser?->name)))->filter()->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->take(2)->implode('');
    // Profil resmi adresi kişiye ve dosyaya özel: tarayıcı başka kullanıcının resmini yeniden kullanamaz
    $sOwnEmployee = $authUser ? app(\Modules\Hrm\Support\EmployeeAccess::class)->own() : null;
    $sPhotoUrl = $authUser?->avatarUrl() ?: ($sOwnEmployee && $sOwnEmployee->photo_file_id ? route('hrm.self_servis.photo', ['v' => $authUser->id.'-'.$sOwnEmployee->photo_file_id]) : null);
    $sBrand = 'Webtymize HRM';
    $sRouteName = (string) request()->route()?->getName();
    $sDetail = (bool) preg_match('/\.(show|edit|create|form)$/', $sRouteName);
@endphp

<style>
    body { background: var(--bg); }
    .shell { display: flex; min-height: 100vh; }
    .shell-side { flex: 0 0 268px; width: 268px; background: #fff; border-right: 1px solid var(--line); position: sticky; top: 0; height: 100vh; overflow: hidden; display: flex; flex-direction: column; padding: 14px 12px 12px; transition: width .18s, flex-basis .18s; z-index: 30; }
    .shell-brand { display: flex; align-items: center; gap: 10px; padding: 4px 6px 14px; min-height: 58px; }
    .shell-brand .mark { flex: 0 0 38px; width: 38px; height: 38px; border-radius: 11px; background: var(--primary); color: #fff; font-weight: 800; font-size: 18px; display: flex; align-items: center; justify-content: center; overflow: hidden; }
    .shell-brand .mark img { width: 100%; height: 100%; object-fit: contain; background: #fff; padding: 3px; }
    .shell-brand .name { flex: 1; font-weight: 800; font-size: 17px; letter-spacing: -.2px; color: #111; white-space: nowrap; line-height: 1.2; min-width: 0; overflow: hidden; text-overflow: ellipsis; }
    .shell-brand .name.logo-only { display: none; }
    .shell-brand .mark.wide { flex: 0 1 auto; width: auto; max-width: 150px; height: 40px; background: none; border-radius: 0; }
    .shell-brand .mark.wide img { width: auto; max-width: 150px; height: 40px; background: none; padding: 0; }
    .shell-brand .logo-wide { display: block; flex: 1 1 auto; min-width: 0; height: 34px; max-width: 170px; object-fit: contain; object-position: left center; }
    .shell-brand .w-only { display: none; width: 46px; height: 28px; object-fit: contain; }
    .shell-brand .sr-name { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
    .shell-nav { flex: 1 1 auto; min-height: 0; overflow-y: auto; overflow-x: hidden; margin: 0 -4px; padding: 0 4px; }
    .shell-brand { flex: 0 0 auto; }
    .shell-user { flex: 0 0 auto; display: flex; align-items: center; gap: 10px; margin-top: 8px; padding: 10px; border: 1px solid var(--line); border-radius: 14px; text-decoration: none; color: var(--text); background: #fafafc; }
    .shell-user:hover { background: color-mix(in srgb, var(--primary) 6%, #fff); }
    .shell-user .u-av { position: relative; flex: 0 0 36px; width: 36px; height: 36px; border-radius: 50%; background: var(--primary); color: #fff; font-weight: 700; font-size: 13px; display: flex; align-items: center; justify-content: center; overflow: hidden; }
    .shell-user .u-av img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
    .shell-user .u-txt { min-width: 0; line-height: 1.3; }
    .shell-user .u-name { font-weight: 700; font-size: 13.5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .shell-user .u-role { font-size: 12px; color: var(--muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .shell.collapsed .shell-user { justify-content: center; padding: 8px 0; border-color: transparent; background: none; }
    .shell.collapsed .shell-user .u-txt { display: none; }
    .shell-nav .badge { margin: 0 0 0 auto; padding: 2px 7px; border-radius: 999px; background: #fde8dc; color: var(--accent); font-size: 10.5px; font-weight: 800; letter-spacing: .3px; text-transform: uppercase; line-height: 1.4; }
    .shell-nav .badge.count { margin: 0 0 0 auto; display: inline-flex; align-items: center; justify-content: center; flex: 0 0 auto; min-width: 20px; height: 20px; padding: 0 6px; box-sizing: border-box; font-size: 12px; letter-spacing: 0; text-transform: none; font-style: normal; line-height: 1; }
    .shell-nav .badge.beta { background: #e8e8f6; color: var(--primary); }
    .shell.collapsed .shell-nav .badge { display: none; }
    .shell-toggle { flex: 0 0 32px; width: 32px; height: 32px; border: 1px solid var(--line); border-radius: 10px; background: #fff; color: #5a5a6c; cursor: pointer; display: flex; align-items: center; justify-content: center; padding: 0; }
    .shell-toggle:hover { background: color-mix(in srgb, var(--primary) 7%, #fff); color: var(--primary); }
    .shell-toggle svg, .shell-nav a svg { fill: none; stroke: currentColor; stroke-width: 1.7; stroke-linecap: round; stroke-linejoin: round; }
    .shell-toggle svg { width: 18px; height: 18px; }
    .shell-nav a { display: flex; align-items: center; gap: 12px; padding: 10px 12px; margin-bottom: 2px; border-radius: 12px; text-decoration: none; color: #4a4a5c; font-weight: 500; font-size: 14px; line-height: 1.3; white-space: nowrap; transition: background .12s, color .12s; }
    .shell-nav a svg { flex: 0 0 20px; width: 20px; height: 20px; opacity: .8; }
    .shell-nav a:hover { background: color-mix(in srgb, var(--primary) 7%, #fff); color: var(--primary); }
    .shell-nav a.active { background: #ececef; color: #111; font-weight: 700; box-shadow: inset 0 0 0 1px #e1e1e6; }
    .shell-nav a.active svg { opacity: 1; color: #111; }
    .shell-nav .sep { margin: 16px 12px 6px; font-size: 11px; text-transform: uppercase; letter-spacing: .8px; color: #9a9aab; font-weight: 700; white-space: nowrap; }
    .shell-nav .sep:first-child { margin-top: 2px; }

    .shell.collapsed .shell-side { flex-basis: 76px; width: 76px; padding-left: 8px; padding-right: 8px; }
    .shell.collapsed .shell-brand { flex-direction: column; gap: 10px; padding-bottom: 12px; }
    .shell.collapsed .shell-brand .name, .shell.collapsed .shell-brand .logo-wide { display: none; }
    .shell.collapsed .shell-brand .w-only { display: block; }
    .shell.collapsed .shell-brand .mark { display: none; }
    .shell.collapsed .shell-nav a { justify-content: center; padding: 11px 0; }
    .shell.collapsed .shell-nav a span { display: none; }
    .shell.collapsed .shell-nav .sep { height: 1px; margin: 12px 14px; padding: 0; background: var(--line); font-size: 0; }

    .shell-main { flex: 1 1 auto; min-width: 0; display: flex; flex-direction: column; }
    .shell-band { position: sticky; top: 0; z-index: 20; height: 66px; background: #fff; border-bottom: 1px solid var(--line); display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 0 32px; }
    .shell-band .band-title { font-size: 21px; font-weight: 800; color: var(--primary); letter-spacing: -.3px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .shell-band .band-right { display: flex; align-items: center; gap: 14px; }
    .bell { position: relative; width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: #4a4a5c; text-decoration: none; border: 1px solid var(--line); background: #fff; }
    .bell:hover { background: color-mix(in srgb, var(--primary) 7%, #fff); color: var(--primary); }
    .bell svg { width: 20px; height: 20px; fill: none; stroke: currentColor; stroke-width: 1.7; stroke-linecap: round; stroke-linejoin: round; }
    .bell .count { position: absolute; top: -4px; right: -4px; min-width: 18px; padding: 1px 5px; border-radius: 999px; background: var(--accent); color: #fff; font-size: 11px; font-weight: 700; text-align: center; }
    .avatar-menu { position: relative; }
    .avatar-menu summary { list-style: none; cursor: pointer; }
    .avatar-menu summary::-webkit-details-marker { display: none; }
    .avatar { width: 40px; height: 40px; border-radius: 50%; background: var(--primary); color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 14px; overflow: hidden; position: relative; }
    .avatar img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
    .avatar-panel { position: absolute; right: 0; top: 50px; width: 250px; background: #fff; border: 1px solid var(--line); border-radius: 14px; box-shadow: 0 12px 32px rgba(20,20,43,.14); padding: 14px; z-index: 40; }
    .avatar-panel .who-name { font-weight: 700; }
    .avatar-panel .who-mail { font-size: 13px; color: var(--muted); margin-bottom: 10px; word-break: break-all; }
    .avatar-panel a, .avatar-panel button { display: block; width: 100%; text-align: left; padding: 9px 10px; border-radius: 9px; border: 0; background: none; color: var(--text); font-size: 14px; text-decoration: none; cursor: pointer; font-family: inherit; }
    .avatar-panel a:hover, .avatar-panel button:hover { background: #f4f4f8; }
    .avatar-panel form { margin: 0; }



    /* ── Tasarım sistemi (yalnızca ürün adresi): Inter, kartlar, formlar, tema ── */
    @font-face { font-family: 'Inter'; font-style: normal; font-weight: 100 900; font-display: swap; src: url('{{ asset('fonts/inter-latin-ext-wght-normal.woff2') }}') format('woff2'); unicode-range: U+0100-02AF, U+1E00-1EFF, U+20A0-20CF, U+2C60-2C7F, U+A720-A7FF; }
    @font-face { font-family: 'Inter'; font-style: normal; font-weight: 100 900; font-display: swap; src: url('{{ asset('fonts/inter-latin-wght-normal.woff2') }}') format('woff2'); unicode-range: U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212; }
    body { font-family: 'Inter', system-ui, -apple-system, "Segoe UI", sans-serif; font-size: 14px; }
    .shell-body h2 { font-size: 17px; font-weight: 600; }
    .shell-body label { font-size: 13px; font-weight: 500; }
    .shell-body .muted, .shell-body small { font-size: 13px; }
    .shell-body .card { border-radius: 12px; border: 1px solid #e4e4ea; box-shadow: 0 1px 2px rgba(20,20,43,.04); padding: 22px; }
    .crumbs .crumb-cur { font-size: 24px; font-weight: 700; }
    /* Tema: arka plan, üst bar ve butonlar seçilen temayla birlikte değişir */
    .shell-band { background: color-mix(in srgb, var(--primary) 5%, #fff); border-bottom-color: color-mix(in srgb, var(--primary) 14%, #e4e4ea); }
    .shell-side { background: color-mix(in srgb, var(--primary) 2%, #fff); }
    .shell-body .btn { border-radius: 9px; }
    .shell-body .btn.ghost { color: var(--primary); }
    /* Form elemanları */
    .shell-body input:not([type=checkbox]):not([type=radio]):not([type=file]):not([type=hidden]):not([type=range]):not([type=color]),
    .shell-body select, .shell-body textarea { font-family: inherit; font-size: 14px; color: var(--text); background-color: #fff; border: 1px solid #d9d9e2; border-radius: 9px; padding: 0 12px; min-height: 40px; transition: border-color .12s, box-shadow .12s; }
    .shell-body textarea { padding: 10px 12px; line-height: 1.5; }
    .shell-body input::placeholder, .shell-body textarea::placeholder { color: #a9a9b8; }
    .shell-body input:focus, .shell-body select:focus, .shell-body textarea:focus { outline: 0; border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59,130,246,.18); }
    .shell-body select { -webkit-appearance: none; appearance: none; padding-right: 34px; cursor: pointer;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%236b6b7b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");
        background-repeat: no-repeat; background-position: right 11px center; }
    .shell-body input[type=date], .shell-body input[type=datetime-local], .shell-body input[type=time], .shell-body input[type=month] { cursor: pointer; }
    .shell-body input[type=date]::-webkit-calendar-picker-indicator, .shell-body input[type=datetime-local]::-webkit-calendar-picker-indicator { opacity: .55; cursor: pointer; }
    .shell-body input[type=checkbox], .shell-body input[type=radio] { accent-color: var(--primary); width: 16px; height: 16px; }
    /* Filtre satırı: seçim kutuları ile buton aynı yükseklik ve alt çizgide */
    .shell-body form[style*="display: flex"][style*="align-items: end"] > label:not(.hrm-check) { display: flex; flex-direction: column; gap: 5px; margin: 0; }
    .shell-body form[style*="display: flex"][style*="align-items: end"] > label:not(.hrm-check) > br { display: none; }
    .shell-body form[style*="display: flex"][style*="align-items: end"] > label > select, .shell-body form[style*="display: flex"][style*="align-items: end"] > label > input:not([type=checkbox]):not([type=radio]) { display: block; margin: 0; box-sizing: border-box; }
    .shell-body form[style*="display: flex"][style*="align-items: end"] > button.btn, .shell-body form[style*="display: flex"][style*="align-items: end"] > a.btn { display: inline-flex; align-items: center; justify-content: center; box-sizing: border-box; height: 40px; min-height: 40px; padding-top: 0; padding-bottom: 0; margin: 0; }
    /* Boş durum */
    .empty-state { text-align: center; padding: 34px 10px; color: var(--muted); }
    .form-cols { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); column-gap: 22px; align-items: start; }
    .form-cols > * { grid-column: 1 / -1; }
    .form-cols > label:not(:has(textarea, input[type=checkbox], input[type=radio])) { grid-column: auto; }
    .form-cols > label > input:not([type=checkbox]):not([type=radio]), .form-cols > label > select { max-width: none; }
.dp-pop { position: absolute; z-index: 1000; width: 288px; background: #fff; border: 1px solid var(--line); border-radius: 14px; box-shadow: 0 14px 40px rgba(20,20,43,.18); padding: 14px; font-size: 14px; }
    .dp-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; }
    .dp-title { font-weight: 700; }
    .dp-nav { width: 30px; height: 30px; border: 1px solid var(--line); border-radius: 8px; background: #fff; cursor: pointer; font-size: 18px; line-height: 1; color: #4a4a5c; }
    .dp-nav:hover { background: #f0f0f4; }
    .dp-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 2px; text-align: center; }
    .dp-dow { font-size: 11.5px; font-weight: 700; color: #9a9aab; padding: 4px 0; }
    .dp-day { height: 34px; border: 0; border-radius: 9px; background: none; cursor: pointer; font-size: 13.5px; color: var(--text); }
    .dp-day:hover:not(:disabled) { background: #eef0fb; }
    .dp-day.today { box-shadow: inset 0 0 0 1px var(--primary); }
    .dp-day.sel { background: var(--primary); color: #fff; font-weight: 700; }
    .dp-day:disabled { color: #c8c8d2; cursor: not-allowed; }
    .dp-foot { display: flex; justify-content: space-between; margin-top: 10px; padding-top: 10px; border-top: 1px solid var(--line); }
    .dp-link { border: 0; background: none; color: var(--primary); font-weight: 600; cursor: pointer; font-size: 13px; }
    .empty-state svg { width: 44px; height: 44px; fill: none; stroke: #b4b4c4; stroke-width: 1.5; stroke-linecap: round; stroke-linejoin: round; margin-bottom: 10px; }
    .empty-state div { font-size: 14px; }
    /* Sekmeler: alt çizgili modern gezinme */
    .shell-body .hrm-tabs { gap: 24px !important; border-bottom: 1px solid var(--line); margin-bottom: 22px !important; }
    .shell-body .hrm-tabs a.btn { background: none !important; border: 0 !important; border-radius: 0 !important; box-shadow: none !important; padding: 10px 2px !important; margin-bottom: -1px; font-size: 14px !important; font-weight: 600; color: #6b6b7b !important; border-bottom: 2px solid transparent !important; }
    .shell-body .hrm-tabs a.btn:hover { color: var(--primary) !important; }
    .shell-body .hrm-tabs a.btn:not(.ghost) { color: var(--primary) !important; border-bottom-color: var(--primary) !important; }
    .hrm-page.has-slim > .hrm-tabs { align-self: stretch !important; }
    .hrm-page.has-slim > .head.slim { align-self: stretch !important; display: flex; align-items: center; margin: 0 0 22px !important; border-bottom: 1px solid var(--line); padding-bottom: 6px; }
    /* Tablolar: normal yazımlı başlık, ferah satır */
    .shell-body th { text-transform: none; letter-spacing: 0; font-size: 13px; font-weight: 600; color: #5a5a6c; }
    .shell-body td { padding-top: 15px; padding-bottom: 15px; }
    /* Genel arama */
    .crumbs { display: flex; align-items: center; gap: 10px; min-width: 0; white-space: nowrap; }
    .crumbs a { text-decoration: none; }
    .crumbs a.band-app:hover, .crumbs .crumb-link:hover { color: var(--primary); text-decoration: underline; }
    .crumbs .crumb-link { color: #6b6b7b; font-size: 15px; font-weight: 600; }
    .crumbs .crumb-cur { font-size: 20px; font-weight: 800; color: var(--primary); letter-spacing: -.3px; overflow: hidden; text-overflow: ellipsis; }
    .band-left { display: flex; align-items: center; gap: 10px; min-width: 0; flex: 0 1 auto; }
    .band-app { color: #9a9aab; font-size: 14px; font-weight: 600; white-space: nowrap; }
    .band-sep { color: #c3c3cf; }
    .gsearch { position: relative; flex: 1 1 360px; max-width: 420px; margin: 0 18px; }
    .gsearch input { width: 100%; height: 40px; border: 1px solid var(--line); border-radius: 10px; padding: 0 14px 0 38px; font-size: 14px; background: #f7f7fa; font-family: inherit; }
    .gsearch input:focus { outline: 3px solid color-mix(in srgb, var(--primary) 18%, transparent); border-color: var(--primary); background: #fff; }
    .gsearch svg { position: absolute; left: 12px; top: 11px; width: 18px; height: 18px; fill: none; stroke: #9a9aab; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; pointer-events: none; }
    .gsearch-list { position: absolute; left: 0; right: 0; top: 46px; background: #fff; border: 1px solid var(--line); border-radius: 12px; box-shadow: 0 12px 32px rgba(20,20,43,.14); padding: 6px; z-index: 50; display: none; }
    .gsearch-list a { display: flex; justify-content: space-between; gap: 10px; padding: 9px 12px; border-radius: 8px; color: var(--text); text-decoration: none; font-size: 14px; }
    .gsearch-list a small { color: #9a9aab; }
    .gsearch-list a.on, .gsearch-list a:hover { background: #f0f0f4; }
    .gsearch-list .none { padding: 10px 12px; color: var(--muted); font-size: 14px; }
    @media (max-width: 1100px) { .band-app, .band-left .band-sep { display: none; } }
    @media (max-width: 700px) { .gsearch { display: none; } }
    .shell-body { padding: 24px 32px 32px; }
    .shell-body .head h1.page-sub { font-size: 18px; }
    .hrm-page { display: grid; grid-template-columns: minmax(0, 1fr); }
    .hrm-page > * { grid-column: 1 / -1; min-width: 0; }
    .hrm-page.has-slim { grid-template-columns: minmax(0, 1fr) auto; column-gap: 16px; }
    .hrm-page.has-slim > .hrm-tabs { grid-column: 1; grid-row: 1; align-self: start; }
    .hrm-page.has-slim > .head.slim { grid-column: 2; grid-row: 1; margin: 0 0 18px; align-self: start; }
    .hrm-foot { margin: 34px 0 6px; text-align: center; font-size: 13px; color: var(--muted); line-height: 1.7; }
    @media (max-width: 860px) {
        .shell-side { position: fixed; left: 0; top: 0; bottom: 0; transform: translateX(-100%); width: 268px; flex-basis: 268px; }
        .shell.open .shell-side { transform: none; box-shadow: 0 0 40px rgba(0,0,0,.2); }
        .shell-band { padding: 0 16px; }
        .shell-body { padding: 18px 16px 28px; }
    }
</style>

<div class="shell" id="shell">
    <aside class="shell-side">
        <div class="shell-brand">
            <img class="logo-wide" src="{{ asset('img/webtymize-digital-yatay.png') }}" alt="Webtymize">
            <img class="w-only" src="{{ asset('img/webtymize-digital-w.png') }}" alt="Webtymize">
            <span class="sr-name">Webtymize HRM</span>
            <button type="button" class="shell-toggle" id="sideToggle" title="Menüyü aç / kapat" aria-label="Menüyü aç veya kapat">{!! $sSvg('<path d="M4 6h16M4 12h16M4 18h16"/>') !!}</button>
        </div>
        <nav class="shell-nav">
            @foreach ($sMenu as $groupName => $items)
                @if ($groupName !== '')<div class="sep">{{ $groupName }}</div>@endif
                @foreach ($items as $it)
                    <a href="{{ $it['url'] }}" title="{{ $it['label'] }}" class="{{ $it['active'] ? 'active' : '' }}">{!! $sSvg($sIcons[$it['icon']] ?? $sIcons['home']) !!}<span>{{ $it['label'] }}</span>@if (! empty($sBadges[$it['icon']]))<em class="badge {{ is_int($sBadges[$it['icon']][0]) ? 'count' : '' }} {{ $sBadges[$it['icon']][1] ?? '' }}">{{ $sBadges[$it['icon']][0] }}</em>@endif</a>
                @endforeach
            @endforeach
        </nav>
        @if ($authUser)
            <a href="{{ route('profile.edit') }}" class="shell-user" title="{{ $authUser->name }} · Profil ve Hesap">
                <span class="u-av">{{ $sInitials }}@if ($sPhotoUrl)<img src="{{ $sPhotoUrl }}" alt="" onerror="this.remove()">@endif</span>
                <span class="u-txt"><span class="u-name" style="display:block">{{ $authUser->name }}</span><span class="u-role" style="display:block">{{ $me ? $me->panelRoleLabel() : 'Profil ve Hesap' }}</span></span>
            </a>
        @endif
    </aside>

    <div class="shell-main">
        <header class="shell-band">
            <div class="band-left"><nav class="crumbs" aria-label="Sayfa konumu" id="crumbs">@if ($bandTitle !== 'Ana Sayfa')<a class="band-app" href="{{ route('hrm.home') }}">Ana Sayfa</a>@endif<div class="band-title" id="bandTitle" data-menu="{{ $bandTitle }}" data-url="{{ $bandUrl }}">{{ $bandTitle }}</div></nav></div>
            <div class="gsearch" id="gsearch">
                {!! $sSvg('<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>') !!}
                <input type="search" id="gsearchInput" placeholder="Ara…  ( / )" autocomplete="off" aria-label="Ara">
                <div class="gsearch-list" id="gsearchList"></div>
            </div>
            @if ($authUser)
                <div class="band-right">
                    <a href="{{ route('notifications.index') }}" class="bell" title="Bildirimler">{!! $sSvg($sIcons['bell']) !!}@if ($unread)<span class="count">{{ $unread > 99 ? '99+' : $unread }}</span>@endif</a>
                    <details class="avatar-menu" id="avatarMenu">
                        <summary title="{{ $authUser->name }}"><span class="avatar">{{ $sInitials }}@if ($sPhotoUrl)<img src="{{ $sPhotoUrl }}" alt="" onerror="this.remove()">@endif</span></summary>
                        <div class="avatar-panel">
                            <div class="who-name">{{ $authUser->name }}</div>
                            <div class="who-mail" style="word-break:break-all;margin-bottom:2px;">{{ $authUser->email }}</div>@if ($me)<div class="who-mail" style="margin-top:2px;">{{ $me->panelRoleLabel() }}</div>@endif
                            <a href="{{ route('profile.edit') }}">Profil ve Hesap</a>
                            <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit">Çıkış Yap</button></form>
                        </div>
                    </details>
                </div>
            @endif
        </header>

        <div class="shell-body">
            @if (session('status'))
                <div class="alert">{{ session('status') }}</div>
            @endif
            @yield('content')
        </div>
    </div>
</div>

<script>
    (function () {
        var shell = document.getElementById('shell');
        try { if (localStorage.getItem('hrmSide') === '1') shell.classList.add('collapsed'); } catch (e) {}
        document.getElementById('sideToggle').addEventListener('click', function () {
            if (window.matchMedia('(max-width: 860px)').matches) { shell.classList.toggle('open'); return; }
            shell.classList.toggle('collapsed');
            try { localStorage.setItem('hrmSide', shell.classList.contains('collapsed') ? '1' : '0'); } catch (e) {}
        });

        var menu = document.getElementById('avatarMenu');
        document.addEventListener('click', function (e) { if (menu && !menu.contains(e.target)) menu.removeAttribute('open'); });

        // Sayfa başlığı soldaki menü adıdır: sayfanın kendi başlığı menü adı ya da sekme adıyla aynıysa gizlenir,
        // kişi/kayıt adı gibi farklı bir başlıksa alt başlık olarak kalır. Yeni kayıt gibi işlem butonları sekmelerle aynı satıra alınır.
        var seen = {};
        document.querySelectorAll('.shell-body .alert').forEach(function (a) {
            var k = a.className + '|' + a.textContent.replace(/\s+/g, ' ').trim();
            if (seen[k]) a.remove(); else seen[k] = 1;
        });

        var activeTab = document.querySelector('.shell-body .hrm-tabs a.btn:not(.ghost)');

        var tr = function (t) { return (t || '').replace(/\s+/g, ' ').trim().toLocaleLowerCase('tr'); };
        var known = [tr(document.getElementById('bandTitle').getAttribute('data-menu'))];
        document.querySelectorAll('.shell-body .hrm-tabs a').forEach(function (a) { known.push(tr(a.textContent)); });
        var isDetail = {{ $sDetail ? 'true' : 'false' }};
        var stem = function (w) { return tr(w).replace(/[^a-zçğıöşü0-9 ]/g, '').slice(0, 4); };
        var tabName = activeTab ? activeTab.textContent : '';
        var sameTopic = function (title) {
            if (isDetail || !tabName) return false;
            var tabStems = tr(tabName).split(' ').filter(function (w) { return w.length >= 4; }).map(stem);
            return title.split(' ').some(function (w) { return w.length >= 4 && tabStems.indexOf(stem(w)) !== -1; });
        };
        var page = document.querySelector('.shell-body .hrm-page');
        document.querySelectorAll('.shell-body .head > h1').forEach(function (h) {
            var head = h.parentElement;
            if (known.indexOf(tr(h.textContent)) === -1 && !sameTopic(tr(h.textContent))) { h.classList.add('page-sub'); return; }
            h.style.display = 'none';
            var rest = Array.prototype.some.call(head.children, function (c) { return c !== h; });
            if (!rest) { head.style.display = 'none'; return; }
            if (page && head.parentElement === page && page.querySelector(':scope > .hrm-tabs')) {
                head.classList.add('slim');
                page.classList.add('has-slim');
            }
        });



        // Çok alanlı formlar: geniş ekranda 2-3 sütun, dar ekranda tek sütun
        document.querySelectorAll('.shell-body form').forEach(function (f) {
            if ((f.getAttribute('style') || '').indexOf('display: flex') !== -1 || f.method.toLowerCase() === 'get') return;
            var labels = Array.prototype.filter.call(f.children, function (c) {
                return c.tagName === 'LABEL' && !c.querySelector('input[type=checkbox], input[type=radio], textarea');
            });
            if (labels.length >= 4) f.classList.add('form-cols');
        });

        // Boş durum: tek satırlık "kayıt yok" tablolarına ikon ekle
        document.querySelectorAll('.shell-body table tbody').forEach(function (tb) {
            var rows = tb.querySelectorAll(':scope > tr');
            if (rows.length !== 1) return;
            var cell = rows[0].querySelector('td[colspan]');
            if (!cell || rows[0].children.length !== 1 || cell.querySelector('a, button, form, input')) return;
            var text = cell.textContent.replace(/\s+/g, ' ').trim(); if (!text) return;
            cell.innerHTML = '<div class="empty-state"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.5 5.1L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.5-6.9A2 2 0 0 0 16.7 4H7.3a2 2 0 0 0-1.8 1.1z"/></svg><div></div></div>';
            cell.querySelector('.empty-state div').textContent = text;
            var act = Array.prototype.find.call(document.querySelectorAll('.shell-body a.btn.accent'), function (a) {
                return !a.closest('table, form') && !/disa-aktar|indir|export/.test(a.getAttribute('href') || '');
            });
            if (act) {
                var add = document.createElement('a'); add.className = 'btn small accent'; add.href = act.href; add.textContent = act.textContent.trim();
                add.style.marginTop = '12px'; cell.querySelector('.empty-state').appendChild(add);
            }
        });

        // Breadcrumb: Webtymize HRM › Menü › Sekme › (kayıt). Üst seviyeler tıklanabilir, sonuncusu geçerli sayfadır.
        (function () {
            var bandEl = document.getElementById('bandTitle');
            var menuName = bandEl.getAttribute('data-menu'), menuUrl = bandEl.getAttribute('data-url');
            var trail = [{ t: menuName, u: menuUrl }];
            if (activeTab) {
                var tn = activeTab.textContent.replace(/\s+/g, ' ').trim();
                if (tn && tr(tn) !== tr(menuName)) trail.push({ t: tn, u: activeTab.href });
            }
            var detail = document.querySelector('.shell-body .head > h1.page-sub');
            if (isDetail && detail) trail.push({ t: detail.textContent.replace(/\s+/g, ' ').trim(), u: null });
            var box = document.getElementById('crumbs');
            while (bandEl.nextSibling) bandEl.parentNode.removeChild(bandEl.nextSibling);
            bandEl.parentNode.removeChild(bandEl);
            trail.forEach(function (c, n) {
                var last = n === trail.length - 1;
                if (box.children.length) { var sep = document.createElement('span'); sep.className = 'band-sep'; sep.textContent = '›'; box.appendChild(sep); }
                var el = document.createElement(!last && c.u ? 'a' : 'span');
                el.className = last ? 'crumb-cur' : 'crumb-link'; el.textContent = c.t;
                if (!last && c.u) el.href = c.u;
                if (last) el.setAttribute('aria-current', 'page');
                box.appendChild(el);
            });
        })();

        // Genel arama: sol menüdeki sayfalar anında, panelin içindeki kayıtlar (proje, görev, kişi...) sunucudan aranır
        (function () {
            var input = document.getElementById('gsearchInput'), list = document.getElementById('gsearchList');
            if (!input) return;
            var searchUrl = '{{ route('hrm.quicksearch') }}';
            var items = Array.prototype.map.call(document.querySelectorAll('.shell-nav a'), function (a) {
                var grp = ''; var el = a.previousElementSibling;
                while (el) { if (el.classList.contains('sep')) { grp = el.textContent.trim(); break; } el = el.previousElementSibling; }
                return { label: a.getAttribute('title') || a.textContent.trim(), url: a.href, group: grp || 'Menü' };
            });
            var norm = function (t) { return (t || '').toLocaleLowerCase('tr').replace(/\s+/g, ' ').trim(); };
            var cur = -1, shown = [], extra = [], timer = null, seq = 0, pending = false;
            function render() {
                var q = norm(input.value);
                if (!q) { list.style.display = 'none'; return; }
                var menu = items.filter(function (i) { return norm(i.label).indexOf(q) !== -1; });
                shown = menu.concat(extra);
                list.innerHTML = '';
                if (!shown.length) { list.innerHTML = '<div class="none">' + (pending ? 'Aranıyor…' : 'Sonuç bulunamadı') + '</div>'; }
                shown.forEach(function (i, n) {
                    var a = document.createElement('a'); a.href = i.url;
                    a.innerHTML = '<span></span><small></small>'; a.firstChild.textContent = i.label;
                    a.lastChild.textContent = i.sub ? (i.group + ' · ' + i.sub) : i.group;
                    if (n === cur) a.className = 'on';
                    list.appendChild(a);
                });
                list.style.display = 'block';
            }
            function fetchExtra() {
                var q = input.value.trim();
                if (q.length < 2) { extra = []; pending = false; render(); return; }
                var my = ++seq; pending = true;
                fetch(searchUrl + '?q=' + encodeURIComponent(q), { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, credentials: 'same-origin' })
                    .then(function (r) { return r.ok ? r.json() : { results: [] }; })
                    .then(function (j) { if (my !== seq) return; pending = false; extra = (j.results || []); render(); })
                    .catch(function () { if (my !== seq) return; pending = false; extra = []; render(); });
            }
            input.addEventListener('input', function () { cur = 0; extra = []; render(); clearTimeout(timer); timer = setTimeout(fetchExtra, 220); });
            input.addEventListener('keydown', function (e) {
                if (e.key === 'ArrowDown') { cur = Math.min(cur + 1, shown.length - 1); render(); e.preventDefault(); }
                else if (e.key === 'ArrowUp') { cur = Math.max(cur - 1, 0); render(); e.preventDefault(); }
                else if (e.key === 'Enter' && shown[cur < 0 ? 0 : cur]) { window.location = shown[cur < 0 ? 0 : cur].url; e.preventDefault(); }
                else if (e.key === 'Escape') { input.value = ''; list.style.display = 'none'; input.blur(); }
            });
            document.addEventListener('click', function (e) { if (!document.getElementById('gsearch').contains(e.target)) list.style.display = 'none'; });
            document.addEventListener('keydown', function (e) {
                if (e.key === '/' && !/^(INPUT|TEXTAREA|SELECT)$/.test((document.activeElement || {}).tagName || '')) { e.preventDefault(); input.focus(); }
            });
        })();
    })();
</script>
<script src="{{ asset('js/hrm-datepicker.js') }}?v={{ @filemtime(public_path('js/hrm-datepicker.js')) ?: 1 }}" defer></script>
