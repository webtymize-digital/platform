@php
    $pAccess = app(\Modules\Hrm\Support\HrmAccess::class);
    $pSettings = app(\Modules\Hrm\Support\HrmSettings::class);
    $pManage = $pAccess->can('performans.update') && ($pAccess->isAdmin() || $pAccess->scope() === 'all');
    $tabs = [];
    if ($pSettings->featureEnabled('performans', 'hedef')) {
        $tabs[] = ['Hedefler', route('hrm.performans.goals.index'), request()->routeIs('hrm.performans.goals.*')];
    }
    if ($pSettings->featureEnabled('performans', 'degerlendirme')) {
        $tabs[] = ['Değerlendirmelerim', route('hrm.performans.mine'), request()->routeIs('hrm.performans.mine', 'hrm.performans.fill')];
        $tabs[] = ['Rapor ve Sonuçlar', route('hrm.performans.report'), request()->routeIs('hrm.performans.report*', 'hrm.performans.result')];
        $tabs[] = ['Dönemler', route('hrm.performans.cycles'), request()->routeIs('hrm.performans.cycles*')];
        if ($pManage) {
            $tabs[] = ['Formlar', route('hrm.performans.forms'), request()->routeIs('hrm.performans.forms*')];
        }
    }
    if ($pSettings->featureEnabled('performans', 'geri_bildirim')) {
        $tabs[] = ['Geri Bildirim', route('hrm.performans.feedback.index'), request()->routeIs('hrm.performans.feedback.*')];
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
