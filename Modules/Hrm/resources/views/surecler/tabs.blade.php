@php
    $sAccess = app(\Modules\Hrm\Support\HrmAccess::class);
    $tabs = [['Süreçler', route('hrm.surecler.index'), request()->routeIs('hrm.surecler.index', 'hrm.surecler.show', 'hrm.surecler.create')]];
    if ($sAccess->can('surecler.create')) {
        $tabs[] = ['Görev Şablonları', route('hrm.surecler.templates'), request()->routeIs('hrm.surecler.templates*')];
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
