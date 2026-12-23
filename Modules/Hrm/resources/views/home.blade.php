@extends('hrm::layout')

@section('title', 'İnsan Kaynakları')

@section('hrm')
    <div class="head"><h1>İnsan Kaynakları</h1></div>

    @if ($modules->isEmpty())
        <div class="card">
            <p class="muted" style="margin: 0;">Şu anda erişebileceğiniz açık bir İK modülü yok.
                @if (app(\Modules\Hrm\Support\HrmAccess::class)->can('ayarlar.manage'))
                    <a href="{{ route('hrm.settings.edit') }}">Modül ayarlarından</a> kullanacağınız modülleri açabilirsiniz.
                @else
                    Yöneticinizden yetki isteyebilirsiniz.
                @endif
            </p>
        </div>
    @else
        <div class="hrm-grid2">
            @foreach ($modules as $key => $module)
                <a href="{{ $module['ready'] ? route("hrm.$key.index") : route('hrm.module', ['module' => $key]) }}" class="card" style="text-decoration: none; color: inherit; margin: 0;">
                    <h2 style="margin-bottom: 6px;">{{ $module['name'] }}</h2>
                    <p class="muted" style="margin: 0; font-size: 14px;">{{ $module['desc'] }}</p>
                </a>
            @endforeach
        </div>
    @endif
@endsection
