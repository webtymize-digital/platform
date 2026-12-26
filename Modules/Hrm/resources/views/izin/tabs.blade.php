@php
    $izAccess = app(\Modules\Hrm\Support\HrmAccess::class);
    $izSettings = app(\Modules\Hrm\Support\HrmSettings::class);
    $tabs = [['İzin talepleri', route('hrm.izin.index'), request()->routeIs('hrm.izin.index', 'hrm.izin.create')]];
    if ($izSettings->featureEnabled('izin', 'takvim')) {
        $tabs[] = ['Takvim', route('hrm.izin.calendar'), request()->routeIs('hrm.izin.calendar')];
    }
    $tabs[] = ['Bakiyeler', route('hrm.izin.balances.index'), request()->routeIs('hrm.izin.balances.*')];
    if ($izSettings->featureEnabled('izin', 'devamsizlik')) {
        $tabs[] = ['Devamsızlık', route('hrm.izin.absences.index'), request()->routeIs('hrm.izin.absences.*')];
    }
    $tabs[] = ['Resmi Tatiller', route('hrm.izin.holidays.index'), request()->routeIs('hrm.izin.holidays.*')];
    if ($izAccess->can('izin.update')) {
        $tabs[] = ['İzin Türleri', route('hrm.izin.types.index'), request()->routeIs('hrm.izin.types.*')];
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
