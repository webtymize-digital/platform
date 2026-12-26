@php
    $eSettings = app(\Modules\Hrm\Support\HrmSettings::class);
    $eAccess = app(\Modules\Hrm\Support\HrmAccess::class);
    $eTabs = [['İçe aktarma', route('hrm.entegrasyon.index'), request()->routeIs('hrm.entegrasyon.index', 'hrm.entegrasyon.show')]];
    if ($eSettings->featureEnabled('entegrasyon', 'disa_aktar') && $eAccess->can('entegrasyon.export')) {
        $eTabs[] = ['Dışa aktarma', route('hrm.entegrasyon.export'), request()->routeIs('hrm.entegrasyon.export')];
    }
    if ($eSettings->featureEnabled('entegrasyon', 'api') && $eAccess->can('entegrasyon.update')) {
        $eTabs[] = ['API anahtarları', route('hrm.entegrasyon.api'), request()->routeIs('hrm.entegrasyon.api')];
        $eTabs[] = ['Webhook’lar', route('hrm.entegrasyon.webhooks'), request()->routeIs('hrm.entegrasyon.webhooks')];
    }
@endphp
<div class="hrm-tabs" style="display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 18px;">
    @foreach ($eTabs as [$label, $url, $active])
        <a href="{{ $url }}" class="btn small {{ $active ? '' : 'ghost' }}">{{ $label }}</a>
    @endforeach
</div>
@if (session('status'))
    <div class="alert">{{ session('status') }}</div>
@endif
@if ($errors->any())
    <div class="alert error">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
@endif
