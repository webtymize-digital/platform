@extends('admin.layout')

@section('title', 'Ürünler')

@section('content')
    <div class="head"><h1>Ürün kataloğu</h1></div>

    <div class="card" style="padding: 8px 22px;">
        <table>
            <thead><tr><th>Anahtar</th><th>Ad</th><th>Durum</th><th>Aktif abonelik</th><th></th></tr></thead>
            <tbody>
                @foreach ($products as $product)
                    @php($f = 'product-'.$product->id)
                    <tr>
                        <td class="muted"><code>{{ $product->key }}</code></td>
                        <td><input form="{{ $f }}" name="name" type="text" value="{{ $product->name }}" maxlength="80" required style="padding: 7px 9px;"></td>
                        <td>
                            <select form="{{ $f }}" name="is_active" style="padding: 7px 9px; width: auto;">
                                <option value="1" @selected($product->is_active)>Açık</option>
                                <option value="0" @selected(! $product->is_active)>Kapalı</option>
                            </select>
                        </td>
                        <td>{{ $counts[$product->key] ?? 0 }} firma</td>
                        <td style="text-align: right;">
                            <form id="{{ $f }}" method="POST" action="{{ route('panel.products.update', $product) }}">
                                @csrf @method('PUT')
                                <button type="submit" class="btn ghost" style="padding: 6px 12px;">Kaydet</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="hint">Kapatılan ürün tüm firmalarda erişime kapanır; abonelik kayıtları ve ürün verileri silinmez. Ürün anahtarı bir kez belirlenir, sonradan değiştirilemez.</p>

    <div class="card" style="margin-top: 22px;">
        <h2>Yeni ürün ekle</h2>
        <form method="POST" action="{{ route('panel.products.store') }}">
            @csrf
            <div class="row">
                <div class="field">
                    <label for="name">Ürün adı</label>
                    <input id="name" name="name" type="text" value="{{ old('name') }}" maxlength="80" required placeholder="Örn. Muhasebe">
                    @error('name')<div class="err">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="key">Ürün anahtarı</label>
                    <input id="key" name="key" type="text" value="{{ old('key') }}" maxlength="30" required placeholder="Örn. muhasebe" autocapitalize="none">
                    <div class="hint">Küçük harf, rakam ve tire. Sonradan değiştirilemez.</div>
                    @error('key')<div class="err">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="field" style="max-width: 240px;">
                <label for="is_active">Durum</label>
                <select id="is_active" name="is_active">
                    <option value="1" @selected(old('is_active', '1') === '1')>Açık</option>
                    <option value="0" @selected(old('is_active') === '0')>Kapalı</option>
                </select>
            </div>
            <button type="submit" class="btn accent">Ürünü ekle</button>
        </form>
        <p class="hint" style="margin-top: 14px;">Ürünü ekledikten sonra <a href="{{ route('panel.plans.index') }}">Paketler</a> sayfasından paket fiyatlarını girin; firmalara abonelik sayfasından atayabilirsiniz. Ürünün uygulaması hazır olana kadar müşteri alanında "Yakında" görünür.</p>
    </div>
@endsection
