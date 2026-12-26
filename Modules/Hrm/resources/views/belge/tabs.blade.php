@php
    $bAccess = app(\Modules\Hrm\Support\HrmAccess::class);
    $bSettings = app(\Modules\Hrm\Support\HrmSettings::class);
    $tabs = [['Belgeler', route('hrm.belge.index'), request()->routeIs('hrm.belge.index', 'hrm.belge.show', 'hrm.belge.edit', 'hrm.belge.create')]];
    if ($bAccess->can('belge.update')) {
        $tabs[] = ['Kategoriler', route('hrm.belge.categories.index'), request()->routeIs('hrm.belge.categories.*')];
    }
    if ($bSettings->featureEnabled('belge', 'erisim_gecmisi') && $bAccess->can('denetim.view')) {
        $tabs[] = ['Erişim Geçmişi', route('hrm.belge.access-log'), request()->routeIs('hrm.belge.access-log')];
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
