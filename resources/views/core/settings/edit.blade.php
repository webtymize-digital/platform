@extends('core.app')

@section('title', 'Ayarlar · '.$organization->name)

@section('content')
    <div class="head"><h1>Ayarlar</h1></div>

    @if ($errors->any())
        <div class="alert error">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <form method="POST" action="{{ route('settings.update') }}">
        @csrf @method('PUT')

        <div class="card">
            <h2>Firma bilgileri</h2>
            <label style="display:block;font-weight:600;margin-bottom:6px;">Firma adı</label>
            @if ($canRename)
                <input type="text" name="name" value="{{ old('name', $organization->name) }}" required maxlength="120" style="width: 100%; max-width: 420px;">
            @else
                <input type="text" value="{{ $organization->name }}" disabled style="width: 100%; max-width: 420px; background: var(--bg);">
                <p class="muted" style="margin: 6px 0 0; font-size: 13px;">Firma adını yalnızca Sahip değiştirebilir.</p>
            @endif
            <p class="muted" style="margin: 12px 0 0; font-size: 13px;">Adres: {{ $organization->subdomain }}.{{ config('platform.domain') }} (değişiklik için Webtymize ile iletişime geçin)</p>
        </div>

        <div class="card">
            <h2>Tema</h2>
            @php($current = old('preset', $theme['preset'] ?? 'webtymize'))
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 12px; margin-bottom: 16px;">
                @foreach ($presets as $key => $p)
                    <label style="border: 2px solid {{ $current === $key ? 'var(--accent)' : 'var(--line)' }}; border-radius: 10px; padding: 12px; cursor: pointer; display: block;">
                        <input type="radio" name="preset" value="{{ $key }}" @checked($current === $key) style="margin-right: 6px;">
                        <strong>{{ $p['name'] }}</strong>
                        <div style="display: flex; gap: 6px; margin-top: 10px;">
                            <span style="width: 34px; height: 22px; border-radius: 6px; background: {{ $p['primary'] }};"></span>
                            <span style="width: 34px; height: 22px; border-radius: 6px; background: {{ $p['accent'] }};"></span>
                        </div>
                    </label>
                @endforeach
                <label style="border: 2px solid {{ $current === 'custom' ? 'var(--accent)' : 'var(--line)' }}; border-radius: 10px; padding: 12px; cursor: pointer; display: block;">
                    <input type="radio" name="preset" value="custom" @checked($current === 'custom') style="margin-right: 6px;">
                    <strong>Özel renkler</strong>
                    <div style="display: flex; gap: 8px; margin-top: 10px; align-items: center; font-size: 13px;">
                        <input type="color" name="primary" value="{{ old('primary', $theme['primary'] ?? $colors['primary']) }}" title="Ana renk" style="width: 40px; height: 28px; border: 0; padding: 0;">
                        <input type="color" name="accent" value="{{ old('accent', $theme['accent'] ?? $colors['accent']) }}" title="Vurgu rengi" style="width: 40px; height: 28px; border: 0; padding: 0;">
                    </div>
                </label>
            </div>
            <p class="muted" style="margin: 0 0 14px; font-size: 13px;">Ana renk üst menüde, vurgu rengi önemli butonlarda kullanılır. Özel renklerde, üzerlerindeki beyaz yazının okunabilmesi için çok açık renkler kabul edilmez.</p>
            <button type="submit" class="btn">Kaydet</button>
        </div>
    </form>

    <div class="card">
        <h2>Logo</h2>
        <div style="display: flex; gap: 18px; align-items: center; flex-wrap: wrap;">
            @if ($organization->logoPath())
                <img src="{{ route('branding.logo', ['v' => $theme['logo_version'] ?? '1']) }}" alt="Logo" style="height: 56px; max-width: 220px; object-fit: contain; border: 1px solid var(--line); border-radius: 8px; padding: 6px; background: #fff;">
                <form method="POST" action="{{ route('settings.logo.remove') }}" class="inline" onsubmit="return confirm('Logo kaldırılsın mı?');">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn small danger">Logoyu kaldır</button>
                </form>
            @else
                <span class="muted">Henüz logo yok.</span>
            @endif
        </div>
        <form method="POST" action="{{ route('settings.logo.upload') }}" enctype="multipart/form-data" style="display: flex; gap: 10px; align-items: center; margin-top: 16px; flex-wrap: wrap;">
            @csrf
            <input type="file" name="logo" accept="image/png,image/jpeg,image/webp" required>
            <button type="submit" class="btn">Yükle</button>
        </form>
        <p class="muted" style="margin: 10px 0 0; font-size: 13px;">PNG, JPG veya WebP; en fazla 1 MB ve 2000×2000 piksel. Güvenlik nedeniyle SVG kabul edilmez.</p>
    </div>
@endsection
