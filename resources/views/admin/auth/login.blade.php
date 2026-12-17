@extends('admin.layout')

@section('title', 'Giriş')

@section('content')
    <div class="card" style="max-width: 400px; margin: 60px auto;">
        <h1 style="margin-bottom: 6px;">Webtymize Yönetim Paneli</h1>
        <p class="muted" style="margin: 0 0 20px;">Yalnızca Webtymize ekibi içindir.</p>

        <form method="POST" action="{{ route('panel.login.store') }}">
            @csrf
            <div class="field">
                <label for="email">E-posta</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            </div>
            <div class="field">
                <label for="password">Şifre</label>
                <input id="password" name="password" type="password" required autocomplete="current-password">
                @error('email') <div class="err">{{ $message }}</div> @enderror
            </div>
            <button type="submit" class="btn" style="width: 100%;">Giriş yap</button>
        </form>
    </div>
@endsection
