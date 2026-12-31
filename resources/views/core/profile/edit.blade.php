@extends('core.app')

@section('title', 'Profil')

@section('content')
    @php($field = 'width: 100%; max-width: 420px; margin-bottom: 14px;')
    <div class="head"><h1>Profil ve Hesap</h1></div>

    @if ($errors->any())
        <div class="alert error">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="card">
        <h2>Bilgilerim</h2>
        <form method="POST" action="{{ route('profile.update') }}">
            @csrf @method('PUT')
            <label style="display:block;font-weight:600;margin-bottom:6px;">Ad soyad</label>
            <input type="text" name="name" value="{{ old('name', $user->name) }}" required maxlength="120" style="{{ $field }}">

            <label style="display:block;font-weight:600;margin-bottom:6px;">E-posta</label>
            <input type="email" value="{{ $user->email }}" disabled style="{{ $field }} background: var(--bg);">
            <p class="muted" style="margin: -6px 0 14px; font-size: 13px;">E-posta adresi hesabınızın kimliğidir; değiştirmek için çalışma alanı yöneticinizle iletişime geçin.</p>

            <button type="submit" class="btn">Kaydet</button>
        </form>
        <p class="muted" style="margin: 16px 0 0; font-size: 13px;">Bu çalışma alanındaki rolünüz: <strong>{{ $membership?->panelRoleLabel() }}</strong>. Hesabınız birden fazla çalışma alanında kullanılıyorsa ad ve şifre değişikliği hepsinde geçerli olur.</p>
    </div>

    <div class="card">
        <h2>Profil Resmi</h2>
        <div style="display: flex; gap: 18px; align-items: center; flex-wrap: wrap;">
            <span style="width: 72px; height: 72px; border-radius: 50%; background: var(--primary); color: #fff; font-weight: 700; font-size: 24px; display: flex; align-items: center; justify-content: center; overflow: hidden; flex: 0 0 72px;">
                @if ($user->avatarUrl())<img src="{{ $user->avatarUrl() }}" alt="" style="width: 100%; height: 100%; object-fit: cover;">@else{{ collect(preg_split('/\s+/u', trim($user->name)))->filter()->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->take(2)->implode('') }}@endif
            </span>
            <form method="POST" action="{{ route('profile.avatar') }}" enctype="multipart/form-data" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap; margin: 0;">
                @csrf
                <input type="file" name="avatar" accept="image/png,image/jpeg,image/webp" required>
                <button type="submit" class="btn">Yükle</button>
            </form>
            @if ($user->avatar_path)
                <form method="POST" action="{{ route('profile.avatar.remove') }}" class="inline" onsubmit="return confirm('Profil resmi kaldırılsın mı?');">@csrf @method('DELETE')<button type="submit" class="btn small danger">Kaldır</button></form>
            @endif
        </div>
        <p class="muted" style="margin: 12px 0 0; font-size: 13px;">JPG, PNG ya da WebP; en fazla 4 MB. Resim kare olarak kırpılır.</p>
    </div>

    <div class="card">
        <h2>Şifre Değiştir</h2>
        <form method="POST" action="{{ route('profile.password') }}">
            @csrf @method('PUT')
            <label style="display:block;font-weight:600;margin-bottom:6px;">Mevcut şifre</label>
            <input type="password" name="current_password" required autocomplete="current-password" style="{{ $field }}">

            <label style="display:block;font-weight:600;margin-bottom:6px;">Yeni şifre (en az 10 karakter)</label>
            <input type="password" name="password" required minlength="10" autocomplete="new-password" style="{{ $field }}">

            <label style="display:block;font-weight:600;margin-bottom:6px;">Yeni şifre (tekrar)</label>
            <input type="password" name="password_confirmation" required autocomplete="new-password" style="{{ $field }}">

            <button type="submit" class="btn accent">Şifreyi Değiştir</button>
        </form>
    </div>
@endsection
