@extends('core.auth.shell')

@section('title', 'Yeni Şifre · '.$organization->name)
@section('brand', $organization->name)

@section('content')
    @php($input = 'width:100%;padding:10px 12px;border:1px solid #d6d6dc;border-radius:8px;font-size:15px;margin-bottom:14px;')
    <div class="card" style="max-width: 420px; margin: 40px auto;">
        <h1>Yeni Şifre Belirle</h1>

        <form method="POST" action="{{ route('password.update') }}" style="margin-top: 18px;">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            <label for="email" style="display:block;font-weight:600;margin-bottom:6px;">E-posta</label>
            <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required autocomplete="email" style="{{ $input }}">

            <label for="password" style="display:block;font-weight:600;margin-bottom:6px;">Yeni şifre (en az 10 karakter)</label>
            <input id="password" name="password" type="password" required minlength="10" autocomplete="new-password" style="{{ $input }}">

            <label for="password_confirmation" style="display:block;font-weight:600;margin-bottom:6px;">Yeni şifre (tekrar)</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" style="{{ $input }}">

            @if ($errors->any())
                <div style="color:#c0392b;margin:0 0 14px;font-size:14px;">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
            @endif

            <button type="submit" style="width:100%;padding:11px;border:0;border-radius:8px;background:var(--accent);color:#fff;font-size:15px;font-weight:600;cursor:pointer;">Şifreyi Kaydet</button>
        </form>
    </div>
@endsection
