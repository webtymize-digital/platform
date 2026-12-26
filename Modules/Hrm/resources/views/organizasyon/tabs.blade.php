@php
    $orgSettings = app(\Modules\Hrm\Support\HrmSettings::class);
    $tabs = [
        ['Departmanlar', route('hrm.organizasyon.index'), request()->routeIs('hrm.organizasyon.index', 'hrm.organizasyon.edit')],
        ['Pozisyonlar', route('hrm.organizasyon.liste.index', ['type' => 'pozisyonlar']), request()->is('ik/organizasyon/liste/pozisyonlar')],
        ['İş unvanları', route('hrm.organizasyon.liste.index', ['type' => 'unvanlar']), request()->is('ik/organizasyon/liste/unvanlar')],
    ];
    if ($orgSettings->featureEnabled('organizasyon', 'sube')) {
        $tabs[] = ['Şubeler', route('hrm.organizasyon.liste.index', ['type' => 'subeler']), request()->is('ik/organizasyon/liste/subeler')];
    }
    if ($orgSettings->featureEnabled('organizasyon', 'sema')) {
        $tabs[] = ['Şema', route('hrm.organizasyon.sema'), request()->routeIs('hrm.organizasyon.sema')];
    }
    if ($orgSettings->featureEnabled('organizasyon', 'gecmis')) {
        $tabs[] = ['Değişiklik Geçmişi', route('hrm.organizasyon.gecmis'), request()->routeIs('hrm.organizasyon.gecmis')];
    }
@endphp
<div class="hrm-tabs" style="display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 18px;">
    @foreach ($tabs as [$label, $url, $active])
        <a href="{{ $url }}" class="btn small {{ $active ? '' : 'ghost' }}">{{ $label }}</a>
    @endforeach
</div>
@if ($errors->any())
    <div class="alert error">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
@endif
