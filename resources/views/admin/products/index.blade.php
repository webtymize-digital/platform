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
    <p class="hint">Kapatılan ürün tüm firmalarda erişime kapanır; abonelik kayıtları ve ürün verileri silinmez. Ürün anahtarı koda bağlı olduğu için değiştirilemez.</p>
@endsection
