@php
    $rAccess = app(\Modules\Hrm\Support\HrmAccess::class);
    $rSettings = app(\Modules\Hrm\Support\HrmSettings::class);
    $tabs = [
        ['Başvurular', route('hrm.ise_alim.index'), request()->routeIs('hrm.ise_alim.index')],
        ['İlanlar', route('hrm.ise_alim.postings.index'), request()->routeIs('hrm.ise_alim.postings.*')],
        ['Adaylar', route('hrm.ise_alim.candidates.index'), request()->routeIs('hrm.ise_alim.candidates.*')],
    ];
    if ($rSettings->featureEnabled('ise_alim', 'gorusme')) {
        $tabs[] = ['Görüşmeler', route('hrm.ise_alim.interviews.index'), request()->routeIs('hrm.ise_alim.interviews.*')];
    }
    if ($rSettings->featureEnabled('ise_alim', 'raporlar')) {
        $tabs[] = ['Raporlar', route('hrm.ise_alim.reports'), request()->routeIs('hrm.ise_alim.reports*')];
    }
    if ($rAccess->can('ise_alim.delete')) {
        $tabs[] = ['Saklama', route('hrm.ise_alim.retention'), request()->routeIs('hrm.ise_alim.retention*')];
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
