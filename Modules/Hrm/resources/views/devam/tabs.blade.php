@php
    $dAccess = app(\Modules\Hrm\Support\HrmAccess::class);
    $dSettings = app(\Modules\Hrm\Support\HrmSettings::class);
    $tabs = [['Giriş / çıkış', route('hrm.devam.index'), request()->routeIs('hrm.devam.index', 'hrm.devam.entries.*')]];
    if ($dSettings->featureEnabled('devam', 'fazla_mesai')) {
        $tabs[] = ['Fazla Mesai', route('hrm.devam.overtime.index'), request()->routeIs('hrm.devam.overtime.*')];
    }
    if ($dSettings->featureEnabled('devam', 'puantaj')) {
        $tabs[] = ['Puantaj', route('hrm.devam.timesheet'), request()->routeIs('hrm.devam.timesheet*')];
    }
    if ($dAccess->can('devam.update') && ($dAccess->isAdmin() || $dAccess->scope() === 'all')) {
        $tabs[] = ['Çalışma Düzenleri', route('hrm.devam.schedules.index'), request()->routeIs('hrm.devam.schedules.*')];
    }
@endphp
<div class="hrm-tabs" style="display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 18px;">
    @foreach ($tabs as [$label, $url, $active])
        <a href="{{ $url }}" class="btn small {{ $active ? '' : 'ghost' }}">{{ $label }}</a>
    @endforeach
</div>
@if (session('status'))
    <div class="alert">{{ session('status') }}</div>
@endif
@if ($errors->any())
    <div class="alert error">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
@endif
