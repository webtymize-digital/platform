@extends('core.auth.shell')

@section('title', 'Şifremi Unuttum · '.$organization->name)
@section('brand', $organization->name)

@section('content')
    <div class="card" style="max-width: 420px; margin: 40px auto;">
        <h1>Şifremi Unuttum</h1>
        <p style="margin-bottom: 20px;">E-posta adresinizi yazın, şifrenizi sıfırlamanız için bir bağlantı gönderelim.</p>

        @if (session('status'))
            <p style="background:#e3f4ea;color:#1e7d4f;padding:12px 14px;border-radius:8px;margin:0 0 16px;font-size:14px;">{{ session('status') }}</p>
        @endif

        <form method="POST" action="{{ route('password.email') }}">
            @csrf
            <label for="email" style="display:block;font-weight:600;margin-bottom:6px;">E-posta</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="email"
                   style="width:100%;padding:10px 12px;border:1px solid #d6d6dc;border-radius:8px;font-size:15px;margin-bottom:14px;">
            @error('email') <p style="color:#c0392b;margin:0 0 14px;font-size:14px;">{{ $message }}</p> @enderror
            <button type="submit" style="width:100%;padding:11px;border:0;border-radius:8px;background:var(--primary);color:#fff;font-size:15px;font-weight:600;cursor:pointer;">Bağlantı Gönder</button>
        </form>
        <p style="margin: 16px 0 0; font-size: 14px;"><a href="{{ route('login') }}" style="color: var(--primary);">← Girişe dön</a></p>
    </div>
@endsection
