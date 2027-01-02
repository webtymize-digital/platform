@extends('core.layout')

@section('title', 'Davet · '.$organization->name)
@section('brand', $organization->name)

@section('content')
    @php($input = 'width:100%;padding:10px 12px;border:1px solid #d6d6dc;border-radius:8px;font-size:15px;margin-bottom:14px;')
    @php($label = 'display:block;font-weight:600;margin-bottom:6px;')
    <div class="card" style="max-width: 440px; margin: 40px auto;">
        <h1>Daveti Kabul Et</h1>
        <p style="margin-bottom: 20px;">
            @if (in_array(request()->attributes->get('product_host'), ['hrm', 'projects', 'crm'], true))
                <strong>{{ config('platform.product_names')[request()->attributes->get('product_host')] }}</strong>'e <strong>{{ $invitation->roleLabel() }}</strong> olarak davet edildiniz.
            @else
                <strong>{{ $organization->name }}</strong> çalışma alanına <strong>{{ $invitation->roleLabel() }}</strong> olarak davet edildiniz.
            @endif
        </p>

        <form method="POST" action="{{ url()->current() }}">
            @csrf
            <label style="{{ $label }}">E-posta</label>
            <input type="email" value="{{ $invitation->email }}" disabled style="{{ $input }} background:#f4f4f2;color:#6b6b7b;">

            @if ($hasAccount)
                <p style="margin: 0 0 14px; font-size: 14px;">Bu e-posta adresiyle zaten bir hesabınız var. Daveti kabul etmek için mevcut şifrenizi girin.</p>
                <label for="password" style="{{ $label }}">Şifre</label>
                <input id="password" name="password" type="password" required autocomplete="current-password" style="{{ $input }}">
            @else
                <label for="name" style="{{ $label }}">Ad soyad</label>
                <input id="name" name="name" type="text" value="{{ old('name') }}" required maxlength="120" autocomplete="name" style="{{ $input }}">

                <label for="password" style="{{ $label }}">Şifre (en az 10 karakter)</label>
                <input id="password" name="password" type="password" required minlength="10" autocomplete="new-password" style="{{ $input }}">

                <label for="password_confirmation" style="{{ $label }}">Şifre (tekrar)</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" style="{{ $input }}">
            @endif

            @if ($errors->any())
                <div style="color:#c0392b;margin:0 0 14px;font-size:14px;">
                    @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
                </div>
            @endif

            <button type="submit"
                    style="width:100%;padding:11px;border:0;border-radius:8px;background:var(--accent);color:#fff;font-size:15px;font-weight:600;cursor:pointer;">
                {{ $hasAccount ? 'Daveti kabul et' : 'Hesabımı oluştur ve katıl' }}
            </button>
        </form>
    </div>
@endsection
