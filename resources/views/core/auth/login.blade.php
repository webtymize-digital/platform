@extends('core.auth.shell')

@section('title', 'Giriş · '.$organization->name)
@section('brand', $organization->name)

@section('content')
    <div class="card" style="max-width: 420px; margin: 40px auto;">
        <h1>Giriş Yap</h1>
        <p style="margin-bottom: 20px;">{{ $organization->name }} çalışma alanına giriş yapın.</p>

        @if (session('status'))
            <p style="background:#e3f4ea;color:#1e7d4f;padding:12px 14px;border-radius:8px;margin:0 0 16px;font-size:14px;">{{ session('status') }}</p>
        @endif

        <form method="POST" action="{{ route('login.store') }}">
            @csrf
            <label for="email" style="display:block;font-weight:600;margin-bottom:6px;">E-posta</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="email"
                   style="width:100%;padding:10px 12px;border:1px solid #d6d6dc;border-radius:8px;font-size:15px;margin-bottom:14px;">

            <label for="password" style="display:block;font-weight:600;margin-bottom:6px;">Şifre</label>
            <input id="password" name="password" type="password" required autocomplete="current-password"
                   style="width:100%;padding:10px 12px;border:1px solid #d6d6dc;border-radius:8px;font-size:15px;margin-bottom:14px;">

            <label style="display:flex;gap:8px;align-items:center;margin-bottom:18px;color:var(--muted);font-size:14px;">
                <input type="checkbox" name="remember" value="1"> Beni hatırla
            </label>

            @error('email')
                <p style="color:#c0392b;margin:0 0 14px;font-size:14px;">{{ $message }}</p>
            @enderror

            <button type="submit"
                    style="width:100%;padding:11px;border:0;border-radius:8px;background:var(--primary);color:#fff;font-size:15px;font-weight:600;cursor:pointer;">
                Giriş Yap
            </button>
        </form>
        <p style="margin: 16px 0 0; font-size: 14px; text-align: center;"><a href="{{ route('password.request') }}" style="color: var(--primary);">Şifremi unuttum</a></p>
    </div>
@endsection
