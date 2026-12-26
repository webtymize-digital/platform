@php
    $eSettings = app(\Modules\Hrm\Support\HrmSettings::class);
    $tabs = [
        ['Eğitimler', route('hrm.egitim.index'), request()->routeIs('hrm.egitim.index', 'hrm.egitim.show', 'hrm.egitim.create', 'hrm.egitim.edit')],
        ['Takvim', route('hrm.egitim.calendar'), request()->routeIs('hrm.egitim.calendar')],
        ['Eğitim geçmişim', route('hrm.egitim.mine'), request()->routeIs('hrm.egitim.mine', 'hrm.egitim.history')],
    ];
    if ($eSettings->featureEnabled('egitim', 'sertifika')) {
        $tabs[] = ['Sertifikalar', route('hrm.egitim.certificates'), request()->routeIs('hrm.egitim.certificates*')];
    }
    $tabs[] = ['Rapor', route('hrm.egitim.report'), request()->routeIs('hrm.egitim.report*')];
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
