@php
    $uAccess = app(\Modules\Hrm\Support\HrmAccess::class);
    $uSettings = app(\Modules\Hrm\Support\HrmSettings::class);
    $tabs = [['Ücretler', route('hrm.ucret.index'), request()->routeIs('hrm.ucret.index', 'hrm.ucret.show')]];
    if ($uSettings->featureEnabled('ucret', 'degisiklik_onayi') && $uAccess->can('ucret.approve')) {
        $tabs[] = ['Onay Bekleyenler', route('hrm.ucret.approvals'), request()->routeIs('hrm.ucret.approvals')];
    }
    if ($uSettings->featureEnabled('ucret', 'planlama') && ($uAccess->scope() === 'all' || $uAccess->isAdmin())) {
        $tabs[] = ['Planlama', route('hrm.ucret.planning'), request()->routeIs('hrm.ucret.planning')];
    }
    if ($uSettings->featureEnabled('ucret', 'yan_haklar') && $uAccess->can('ucret.update')) {
        $tabs[] = ['Yan Hak Türleri', route('hrm.ucret.types.index'), request()->routeIs('hrm.ucret.types.*')];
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
