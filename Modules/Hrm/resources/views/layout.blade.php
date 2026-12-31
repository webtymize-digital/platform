{{-- İK ortak düzeni: Core üst menüsü + sol menü (yalnızca açık ve yetkili modüller) --}}
@extends('core.app')

@php
    $productShell = request()->attributes->get('product_host') === 'hrm';
    $hrmAccess = app(\Modules\Hrm\Support\HrmAccess::class);
    $hrmModules = \Modules\Hrm\Support\Catalog::modules();
    $canSettings = $hrmAccess->can('ayarlar.manage');
    $canRoles = $hrmAccess->can('roller.manage');
    $visible = array_values(array_diff($hrmAccess->visibleModules(), ['belge']));
    $svg = fn (string $d) => '<svg viewBox="0 0 24 24" aria-hidden="true">'.$d.'</svg>';
    $icons = [
        'home' => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h5v-6h4v6h5V10"/>',
        'personel' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.5 3-5.5 6.5-5.5s6.5 2 6.5 5.5"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14.8c2 .7 3.5 2.3 3.5 5.2"/>',
        'organizasyon' => '<rect x="9" y="3" width="6" height="5" rx="1.5"/><rect x="2.5" y="16" width="6" height="5" rx="1.5"/><rect x="15.5" y="16" width="6" height="5" rx="1.5"/><path d="M12 8v4M5.5 16v-4h13v4"/>',
        'izin' => '<rect x="3" y="4" width="18" height="17" rx="3"/><path d="M8 2v4M16 2v4M3 10h18M9 15l2 2 4-4"/>',
        'devam' => '<circle cx="12" cy="13" r="8"/><path d="M12 9v4l3 2M9 2h6"/>',
        'ise_alim' => '<circle cx="10" cy="8" r="3.5"/><path d="M3 20c0-3.5 3-5.5 7-5.5"/><circle cx="17" cy="17" r="3.5"/><path d="M19.5 19.5L22 22"/>',
        'surecler' => '<path d="M4 6h10M4 12h16M4 18h10"/><path d="M17 4l3 2-3 2M17 16l3 2-3 2"/>',
        'belge' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
        'performans' => '<path d="M3 20h18"/><path d="M5 20v-6M10 20V8M15 20v-9M20 20V4"/>',
        'egitim' => '<path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11.5V16c0 1.5 2.7 3 6 3s6-1.5 6-3v-4.5"/>',
        'ucret' => '<rect x="2.5" y="6" width="19" height="13" rx="3"/><circle cx="12" cy="12.5" r="3"/><path d="M6 10v5M18 10v5"/>',
        'self_servis' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.2 3.6-6.5 8-6.5s8 2.3 8 6.5"/>',
        'rapor' => '<path d="M21 12a9 9 0 1 1-9-9v9z"/><path d="M15 3.5A9 9 0 0 1 20.5 9H15z"/>',
        'bildirim' => '<path d="M18 8a6 6 0 1 0-12 0c0 7-3 8-3 8h18s-3-1-3-8"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>',
        'entegrasyon' => '<path d="M9 7H6a3 3 0 0 0 0 6h3M15 7h3a3 3 0 0 1 0 6h-3M8 10h8"/><path d="M12 14v7M8 21h8"/>',
        'hakkinda' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7.5v.01"/>',
        'ayarlar' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'roller' => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
    ];
    $groups = [
        'Çalışanlar' => ['personel', 'organizasyon', 'surecler', 'self_servis'],
        'Zaman ve İzin' => ['izin', 'devam'],
        'Gelişim' => ['ise_alim', 'performans', 'egitim'],
        'Belgeler ve Ücret' => ['ucret'],
        'Raporlama ve İletişim' => ['rapor', 'bildirim', 'entegrasyon'],
    ];
@endphp

@section('content')
    <style>
        .hrm-grid { display: grid; grid-template-columns: 264px minmax(0, 1fr); gap: 24px; align-items: start; }
        .hrm-side { background: #fff; border-radius: 20px; padding: 16px 12px 18px; box-shadow: 0 1px 3px rgba(20,20,43,.06); position: sticky; top: 16px; max-height: calc(100vh - 32px); overflow-y: auto; }
        .hrm-side a { display: flex; align-items: center; gap: 12px; padding: 10px 12px; margin-bottom: 2px; border-radius: 12px; text-decoration: none; color: #4a4a5c; font-weight: 500; font-size: 14px; line-height: 1.3; transition: background .12s, color .12s; }
        .hrm-side a svg { flex: 0 0 20px; width: 20px; height: 20px; fill: none; stroke: currentColor; stroke-width: 1.7; stroke-linecap: round; stroke-linejoin: round; opacity: .8; }
        .hrm-side a:hover { background: color-mix(in srgb, var(--primary) 7%, #fff); color: var(--primary); }
        .hrm-side a.active { background: color-mix(in srgb, var(--primary) 12%, #fff); color: var(--primary); font-weight: 700; box-shadow: inset 3px 0 0 var(--accent); }
        .hrm-side a.active svg { opacity: 1; color: var(--accent); }
        .hrm-side .sep { margin: 16px 12px 6px; font-size: 11px; text-transform: uppercase; letter-spacing: .8px; color: #9a9aab; font-weight: 700; }
        .hrm-side .sep:first-child { margin-top: 2px; }
        .hrm-foot { margin: 34px 0 6px; text-align: center; font-size: 13px; color: var(--muted); line-height: 1.7; }
        .hrm-check { display: flex; gap: 10px; align-items: flex-start; padding: 8px 0; }
        .hrm-check input { margin-top: 3px; }
        .hrm-grid2 { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 16px; }
        input[type=password], input[type=number], textarea { padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px; font-size: 14px; }
        @media (max-width: 860px) { .hrm-grid { grid-template-columns: 1fr; } .hrm-side { position: static; } }
    </style>

    @if ($productShell)
        {{-- Ürün adresinde sol menüyü ve başlık bandını core.app içindeki hrm::shell çizer --}}
        <div class="hrm-page">
            @yield('hrm')
            <footer class="hrm-foot">
                <div>Webtymize HRM {{ \Modules\Hrm\Support\Catalog::VERSION }}</div>
                <div>Tüm hakları saklıdır. © {{ date('Y') }} | Webtymize Digital</div>
            </footer>
        </div>
    @else
    <div class="hrm-grid">
        <aside class="hrm-side">
            <a href="{{ route('hrm.home') }}" class="{{ request()->routeIs('hrm.home') ? 'active' : '' }}">{!! $svg($icons['home']) !!}<span>Ana Sayfa</span></a>

            @foreach ($groups as $groupName => $keys)
                @php($items = array_values(array_intersect($keys, $visible)))
                @if (count($items))
                    <div class="sep">{{ $groupName }}</div>
                    @foreach ($items as $m)
                        <a href="{{ \Illuminate\Support\Facades\Route::has("hrm.$m.overview") ? route("hrm.$m.overview") : ($hrmModules[$m]['ready'] ? route("hrm.$m.index") : route('hrm.module', ['module' => $m])) }}" class="{{ request()->is('ik/modul/'.$m, 'ik/'.$m, 'ik/'.$m.'/*') ? 'active' : '' }}">{!! $svg($icons[$m] ?? $icons['home']) !!}<span>{{ $hrmModules[$m]['name'] }}</span></a>
                    @endforeach
                @endif
            @endforeach

            @php($others = array_values(array_diff($visible, array_merge(...array_values($groups)))))
            @if (count($others))
                <div class="sep">Diğer</div>
                @foreach ($others as $m)
                    <a href="{{ \Illuminate\Support\Facades\Route::has("hrm.$m.overview") ? route("hrm.$m.overview") : ($hrmModules[$m]['ready'] ? route("hrm.$m.index") : route('hrm.module', ['module' => $m])) }}" class="{{ request()->is('ik/modul/'.$m, 'ik/'.$m, 'ik/'.$m.'/*') ? 'active' : '' }}">{!! $svg($icons[$m] ?? $icons['home']) !!}<span>{{ $hrmModules[$m]['name'] }}</span></a>
                @endforeach
            @endif

            @if ($canSettings || $canRoles)
                <div class="sep">Yönetim</div>
                @if ($canSettings)
                    <a href="{{ route('hrm.settings.edit') }}" class="{{ request()->routeIs('hrm.settings.*') ? 'active' : '' }}">{!! $svg($icons['ayarlar']) !!}<span>Modül Ayarları</span></a>
                @endif
                @if ($canRoles)
                    <a href="{{ route('hrm.roles.index') }}" class="{{ request()->routeIs('hrm.roles.*') ? 'active' : '' }}">{!! $svg($icons['roller']) !!}<span>Roller ve Yetkiler</span></a>
                @endif
            @endif
            <div class="sep">Ürün</div>
            <a href="{{ route('hrm.about') }}" class="{{ request()->routeIs('hrm.about') ? 'active' : '' }}">{!! $svg($icons['hakkinda']) !!}<span>Hakkında</span></a>
        </aside>

        <main>
            @yield('hrm')
            <footer class="hrm-foot">
                <div>Webtymize HRM {{ \Modules\Hrm\Support\Catalog::VERSION }}</div>
                <div>Tüm hakları saklıdır. © {{ date('Y') }} | Webtymize Digital</div>
            </footer>
        </main>
    </div>
    @endif
@endsection
