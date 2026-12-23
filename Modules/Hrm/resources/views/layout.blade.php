{{-- İK ortak düzeni: Core üst menüsü + sol menü (yalnızca açık ve yetkili modüller) --}}
@extends('core.app')

@php
    $hrmAccess = app(\Modules\Hrm\Support\HrmAccess::class);
    $hrmModules = \Modules\Hrm\Support\Catalog::modules();
    $canSettings = $hrmAccess->can('ayarlar.manage');
    $canRoles = $hrmAccess->can('roller.manage');
@endphp

@section('content')
    <style>
        .hrm-grid { display: grid; grid-template-columns: 230px minmax(0, 1fr); gap: 22px; align-items: start; }
        .hrm-side { background: #fff; border-radius: 12px; padding: 10px; box-shadow: 0 1px 2px rgba(0,0,0,.06); position: sticky; top: 16px; }
        .hrm-side a { display: block; padding: 9px 12px; border-radius: 8px; text-decoration: none; color: var(--text); font-weight: 500; font-size: 14px; }
        .hrm-side a:hover { background: rgba(32,31,91,.06); }
        .hrm-side a.active { background: var(--primary); color: #fff; }
        .hrm-side .sep { margin: 10px 12px 4px; font-size: 11px; text-transform: uppercase; letter-spacing: .5px; color: var(--muted); font-weight: 600; }
        .hrm-check { display: flex; gap: 10px; align-items: flex-start; padding: 8px 0; }
        .hrm-check input { margin-top: 3px; }
        .hrm-grid2 { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 16px; }
        input[type=password], input[type=number], textarea { padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px; font-size: 14px; }
        @media (max-width: 860px) { .hrm-grid { grid-template-columns: 1fr; } .hrm-side { position: static; } }
    </style>

    <div class="hrm-grid">
        <aside class="hrm-side">
            <a href="{{ route('hrm.home') }}" class="{{ request()->routeIs('hrm.home') ? 'active' : '' }}">İK ana sayfa</a>

            @if (count($hrmAccess->visibleModules()))
                <div class="sep">Modüller</div>
                @foreach ($hrmAccess->visibleModules() as $m)
                    <a href="{{ $hrmModules[$m]['ready'] ? route("hrm.$m.index") : route('hrm.module', ['module' => $m]) }}" class="{{ request()->is('ik/modul/'.$m, 'ik/'.$m, 'ik/'.$m.'/*') ? 'active' : '' }}">{{ $hrmModules[$m]['name'] }}</a>
                @endforeach
            @endif

            @if ($canSettings || $canRoles)
                <div class="sep">Yönetim</div>
                @if ($canSettings)
                    <a href="{{ route('hrm.settings.edit') }}" class="{{ request()->routeIs('hrm.settings.*') ? 'active' : '' }}">Modül ayarları</a>
                @endif
                @if ($canRoles)
                    <a href="{{ route('hrm.roles.index') }}" class="{{ request()->routeIs('hrm.roles.*') ? 'active' : '' }}">Roller ve yetkiler</a>
                @endif
            @endif
        </aside>

        <main>
            @yield('hrm')
        </main>
    </div>
@endsection
