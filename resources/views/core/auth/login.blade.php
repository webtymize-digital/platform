@extends('core.layout')

@section('title', 'Giriş · '.$organization->name)
@section('brand', $organization->name)

@section('content')
    <div class="card" style="max-width: 420px; margin: 40px auto;">
        <h1>Giriş yap</h1>
        <p style="margin-bottom: 20px;">{{ $organization->name }} çalışma alanına giriş yapın.</p>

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
                Giriş yap
            </button>
        </form>
    </div>
@endsection
