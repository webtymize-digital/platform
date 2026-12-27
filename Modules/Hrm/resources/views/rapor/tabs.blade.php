@php
    $rSettings = app(\Modules\Hrm\Support\HrmSettings::class);
    $rTabs = [['Standart Raporlar', route('hrm.rapor.index'), request()->routeIs('hrm.rapor.index')]];
    if ($rSettings->featureEnabled('rapor', 'ozel_rapor')) {
        $rTabs[] = ['Özel ve Kayıtlı Raporlar', route('hrm.rapor.custom'), request()->routeIs('hrm.rapor.custom', 'hrm.rapor.saved')];
    }
@endphp
<div class="no-print hrm-tabs" style="display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 18px;">
    @foreach ($rTabs as [$label, $url, $active])
        <a href="{{ $url }}" class="btn small {{ $active ? '' : 'ghost' }}">{{ $label }}</a>
    @endforeach
</div>
<style>@media print { .no-print, nav, aside, header { display: none !important; } }</style>
@if (session('status'))
    <div class="alert">{{ session('status') }}</div>
@endif
@if ($errors->any())
    <div class="alert error">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
@endif
