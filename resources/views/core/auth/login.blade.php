@extends('core.auth.shell')

@section('title', 'Giriş · '.$organization->name)
@section('brand', $organization->name)

@section('content')
    <div class="card">
        @if (in_array(request()->attributes->get('product_host'), ['hrm', 'projects', 'crm'], true))
            <h1 style="margin-bottom: 36px;">{{ config('platform.product_names')[request()->attributes->get('product_host')] }}'e Giriş Yapın</h1>
        @else
            <h1>Panele Giriş Yapın</h1>
            <p style="margin-bottom: 30px;">E-posta adresiniz ve şifrenizle giriş yapabilirsiniz.</p>
        @endif

        @if (session('status'))
            <p style="background:#e3f4ea;color:#1e7d4f;padding:12px 14px;border-radius:10px;margin:0 0 18px;font-size:14px;">{{ session('status') }}</p>
        @endif

        <form method="POST" action="{{ route('login.store') }}">
            @csrf
            <label for="email">E-posta Adresi</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" placeholder="ornek@email.com" required autofocus autocomplete="email">

            <label for="password">Şifre</label>
            <input id="password" name="password" type="password" placeholder="Şifrenizi girin" required autocomplete="current-password">

            <label style="display:flex;gap:8px;align-items:center;margin:0 0 22px;color:var(--muted);font-size:14px;font-weight:500;">
                <input type="checkbox" name="remember" value="1" style="width:auto;height:auto;margin:0;"> Beni hatırla
            </label>

            @error('email')
                <p style="color:#c0392b;margin:0 0 16px;font-size:14px;">{{ $message }}</p>
            @enderror

            <button type="submit">Giriş Yap</button>
        </form>
        <p class="auth-links"><a href="{{ route('password.request') }}">Şifremi Unuttum</a></p>
    </div>
@endsection
