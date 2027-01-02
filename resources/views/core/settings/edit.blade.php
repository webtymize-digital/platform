@extends('core.app')

@section('title', 'Ayarlar · '.$organization->name)

@section('content')
    {{-- Kendi ürün adresimizde (hrm.<alan adı>) logo ve üst çubuk sabittir; bu iki alan yalnızca müşteri firmalar içindir --}}
    @php($ownHost = in_array(request()->attributes->get('product_host'), ['hrm', 'projects', 'crm'], true))
    <div class="head"><h1>Ayarlar</h1></div>

    @if ($errors->any())
        <div class="alert error">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <form method="POST" action="{{ route('settings.update') }}">
        @csrf @method('PUT')

        <div class="card">
            <h2>Firma Bilgileri</h2>
            <label style="display:block;font-weight:600;margin-bottom:6px;">Firma adı</label>
            @if ($canRename)
                <input type="text" name="name" value="{{ old('name', $organization->name) }}" required maxlength="120" style="width: 100%; max-width: 420px;">
            @else
                <input type="text" value="{{ $organization->name }}" disabled style="width: 100%; max-width: 420px; background: var(--bg);">
                <p class="muted" style="margin: 6px 0 0; font-size: 13px;">Firma adını yalnızca Sahip değiştirebilir.</p>
            @endif
            <p class="muted" style="margin: 12px 0 0; font-size: 13px;">Adres: {{ $organization->subdomain }}.{{ config('platform.domain') }} (değişiklik için Webtymize ile iletişime geçin)</p>
        </div>

        @unless ($ownHost)
        <div class="card">
            <h2>Üst Çubuk Görünümü</h2>
            @php($brandMode = old('brand_display', $theme['brand_display'] ?? 'both'))
            <div style="display: flex; gap: 22px; flex-wrap: wrap; margin-bottom: 16px;">
                @foreach (\App\Core\Organizations\Theme::BRAND_DISPLAYS as $key => $label)
                    <label style="display: flex; gap: 8px; align-items: center; cursor: pointer;">
                        <input type="radio" name="brand_display" value="{{ $key }}" @checked($brandMode === $key)>
                        {{ $label }}
                    </label>
                @endforeach
            </div>
            <label style="display:block;font-weight:600;margin-bottom:6px;" for="brand_text">Üst çubukta görünecek metin</label>
            <input type="text" id="brand_text" name="brand_text" value="{{ old('brand_text', $theme['brand_text'] ?? '') }}" maxlength="60" placeholder="{{ $organization->name }}" style="width: 100%; max-width: 420px;">
            <p class="muted" style="margin: 8px 0 0; font-size: 13px;">Boş bırakırsanız firma adı görünür. Logo yüklenmemişse metin gösterilir.</p>
        </div>
        @endunless

        <div class="card">
            <h2>Tema</h2>
            @php($current = old('preset', $theme['preset'] ?? 'webtymize'))
            <p class="muted" style="margin: 0 0 14px; font-size: 14px;">Hazır temalardan birini seçin ya da en sondaki "Kendi Renklerim" ile ana rengi, vurgu rengini ve sayfa arka planını kendiniz belirleyin.</p>
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 14px; margin-bottom: 18px;">
                @foreach ($presets as $key => $p)
                    <label style="border: 2px solid {{ $current === $key ? 'var(--accent)' : 'var(--line)' }}; border-radius: 12px; padding: 0; cursor: pointer; display: block; overflow: hidden; background: #fff;">
                        <div style="background: {{ $p['bg'] }}; padding: 12px;">
                            <div style="background: {{ $p['primary'] }}; height: 14px; border-radius: 4px;"></div>
                            <div style="display: flex; gap: 6px; margin-top: 10px;">
                                <span style="flex: 1; height: 34px; background: #fff; border-radius: 6px;"></span>
                                <span style="width: 34px; height: 34px; background: {{ $p['accent'] }}; border-radius: 6px;"></span>
                            </div>
                        </div>
                        <div style="padding: 10px 12px;">
                            <input type="radio" name="preset" value="{{ $key }}" @checked($current === $key) style="margin-right: 6px;">
                            <strong>{{ $p['name'] }}</strong>
                        </div>
                    </label>
                @endforeach
            </div>

            <label style="border: 2px solid {{ $current === 'custom' ? 'var(--accent)' : 'var(--line)' }}; border-radius: 12px; padding: 16px; display: block; background: #fff;">
                <input type="radio" name="preset" value="custom" id="preset_custom" @checked($current === 'custom') style="margin-right: 6px;">
                <strong>Kendi Renklerim</strong>
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 16px; margin-top: 14px;">
                    <div>
                        <div style="font-size: 13px; font-weight: 600; margin-bottom: 6px;">Ana renk <span class="muted" style="font-weight: 400;">(üst çubuk)</span></div>
                        <input type="color" name="primary" value="{{ old('primary', $theme['primary'] ?? $colors['primary']) }}" style="width: 64px; height: 38px; border: 1px solid var(--line); border-radius: 8px; padding: 2px;" onchange="document.getElementById('preset_custom').checked = true;">
                    </div>
                    <div>
                        <div style="font-size: 13px; font-weight: 600; margin-bottom: 6px;">Vurgu rengi <span class="muted" style="font-weight: 400;">(butonlar)</span></div>
                        <input type="color" name="accent" value="{{ old('accent', $theme['accent'] ?? $colors['accent']) }}" style="width: 64px; height: 38px; border: 1px solid var(--line); border-radius: 8px; padding: 2px;" onchange="document.getElementById('preset_custom').checked = true;">
                    </div>
                    <div>
                        <div style="font-size: 13px; font-weight: 600; margin-bottom: 6px;">Sayfa arka planı</div>
                        <input type="color" name="bg" value="{{ old('bg', $theme['bg'] ?? $colors['bg']) }}" style="width: 64px; height: 38px; border: 1px solid var(--line); border-radius: 8px; padding: 2px;" onchange="document.getElementById('preset_custom').checked = true;">
                    </div>
                </div>
            </label>
            <p class="muted" style="margin: 12px 0 18px; font-size: 13px;">Yazılar okunabilsin diye çok açık ana/vurgu renkleri ve çok koyu arka planlar kabul edilmez.</p>
            <button type="submit" class="btn">Kaydet</button>
        </div>
    </form>

    @unless ($ownHost)
    <div class="card">
        <h2>Logo</h2>
        <div style="display: flex; gap: 18px; align-items: center; flex-wrap: wrap;">
            @if ($organization->logoPath())
                <img src="{{ route('branding.logo', ['v' => $theme['logo_version'] ?? '1']) }}" alt="Logo" style="height: 56px; max-width: 220px; object-fit: contain; border: 1px solid var(--line); border-radius: 8px; padding: 6px; background: #fff;">
                <form method="POST" action="{{ route('settings.logo.remove') }}" class="inline" onsubmit="return confirm('Logo kaldırılsın mı?');">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn small danger">Logoyu Kaldır</button>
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
    @endunless

    @if (request()->attributes->get('product_host') === 'projects' && \Illuminate\Support\Facades\Route::has('projects.import.index') && app(\Modules\Projects\Support\ProjectsAccess::class)->isAdmin())
    <div class="card">
        <h2>Kanboard'dan Aktarım</h2>
        <p class="muted" style="margin: 0 0 14px;">Kanboard'daki projeleri, görevleri ve ek dosyaları Projects'e aktarın. Hiçbir şey siz onaylamadan kaydedilmez.</p>
        <a href="{{ route('projects.import.index') }}" class="btn">Aktarım Sayfasını Aç</a>
    </div>
    @endif
@endsection
