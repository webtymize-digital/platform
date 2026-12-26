@php
    $nAccess = app(\Modules\Hrm\Support\HrmAccess::class);
    $tabs = [['Duyurular', route('hrm.bildirim.index'), request()->routeIs('hrm.bildirim.index', 'hrm.bildirim.show')]];
    if ($nAccess->can('bildirim.create')) {
        $tabs[] = ['Duyuru Yönetimi', route('hrm.bildirim.manage'), request()->routeIs('hrm.bildirim.manage', 'hrm.bildirim.create', 'hrm.bildirim.edit')];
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
