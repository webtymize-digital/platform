@extends('admin.layout')

@section('title', 'Paketler ve Fiyatlar')

@php($cell = 'padding: 7px 9px; border: 1px solid #d6d6dc; border-radius: 8px; font-size: 14px; width: 100%;')
@php($money = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'))

@section('content')
    <div class="head">
        <h1>Paketler ve Fiyatlar</h1>
        <span class="muted">Tüm fiyatlar TL ve <strong>KDV dahil</strong> (%20).</span>
    </div>

    @if ($errors->any())
        <div class="alert" style="background:#fbe7e5;color:var(--danger);">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    {{-- 1. Paketler --}}
    <div class="card" style="padding: 18px 22px 8px;">
        <h2>Kapasite Paketleri</h2>
        <p class="hint" style="margin-top: -6px;">Kullanıcı ve depolama limiti işletme genelinde ortaktır; ürün sayısından bağımsızdır. Değişiklik bu paketteki tüm firmalara uygulanır.</p>
        <table>
            <thead><tr><th>Paket</th><th>Kullanıcı</th><th>Depolama (GB)</th><th>Durum</th><th></th></tr></thead>
            <tbody>
                @foreach ($plans as $plan)
                    @php($f = 'plan-'.$plan->id)
                    <tr>
                        <td><input form="{{ $f }}" name="name" value="{{ $plan->name }}" maxlength="60" required style="{{ $cell }}"></td>
                        <td><input form="{{ $f }}" name="max_users" type="number" min="1" value="{{ $plan->max_users }}" required style="{{ $cell }} width: 100px;"></td>
                        <td><input form="{{ $f }}" name="storage_gb" type="number" min="0.1" step="0.1" value="{{ round($plan->storage_mb / 1024, 1) }}" required style="{{ $cell }} width: 110px;"></td>
                        <td>
                            <select form="{{ $f }}" name="is_active" style="{{ $cell }} width: auto;">
                                <option value="1" @selected($plan->is_active)>Satışta</option>
                                <option value="0" @selected(! $plan->is_active)>Kapalı</option>
                            </select>
                        </td>
                        <td style="text-align: right;">
                            <form id="{{ $f }}" method="POST" action="{{ route('panel.plans.update', $plan) }}">
                                @csrf @method('PUT')
                                <button type="submit" class="btn ghost" style="padding: 6px 12px;">Kaydet</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- 2. Ürün fiyatları --}}
    <div class="card">
        <h2>Ürün Fiyatları</h2>
        <p class="hint" style="margin-top: -6px;">Tek ürün alan işletme, seçtiği paketteki ürün fiyatını öder. Boş bırakılan fiyat "tanımsız" sayılır.</p>
        <form method="POST" action="{{ route('panel.plans.prices') }}">
            @csrf @method('PUT')
            <table>
                <thead>
                    <tr>
                        <th>Ürün</th>
                        @foreach ($plans as $plan)<th>{{ $plan->name }}<br><span style="font-weight: 400; text-transform: none;">aylık / yıllık</span></th>@endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($products as $product)
                        <tr>
                            <td><strong>{{ $product->name }}</strong></td>
                            @foreach ($plans as $plan)
                                @php($p = $prices->get($plan->id.'|'.$product->key))
                                <td style="white-space: nowrap;">
                                    <input name="prices[{{ $plan->id }}][{{ $product->key }}][monthly]" type="number" step="0.01" min="0" value="{{ $money($p?->monthly_price) }}" placeholder="aylık" style="{{ $cell }} width: 95px;">
                                    <input name="prices[{{ $plan->id }}][{{ $product->key }}][yearly]" type="number" step="0.01" min="0" value="{{ $money($p?->yearly_price) }}" placeholder="yıllık" style="{{ $cell }} width: 105px;">
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <button type="submit" class="btn" style="margin-top: 14px;">Ürün Fiyatlarını Kaydet</button>
        </form>
    </div>

    {{-- 3. Birlikte alım fiyatları --}}
    <div class="card">
        <h2>Birlikte Alım Fiyatları</h2>
        <p class="hint" style="margin-top: -6px;">Birden fazla ürün birlikte alındığında uygulanacak indirimli toplam fiyat. Kombinasyon için fiyat girilmezse ürün fiyatlarının toplamı uygulanır; girilen fiyat toplamdan yüksekse toplam uygulanır.</p>

        @if ($bundles->isNotEmpty())
            <form method="POST" action="{{ route('panel.plans.bundles.update') }}">
                @csrf @method('PUT')
                <table>
                    <thead>
                        <tr>
                            <th>Ürünler</th>
                            @foreach ($plans as $plan)<th>{{ $plan->name }}<br><span style="font-weight: 400; text-transform: none;">aylık / yıllık</span></th>@endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($bundles as $keys => $byPlan)
                            <tr>
                                <td><strong>{{ collect(explode(',', $keys))->map(fn ($k) => $products->firstWhere('key', $k)?->name ?? $k)->implode(' + ') }}</strong></td>
                                @foreach ($plans as $plan)
                                    @php($b = $byPlan->get($plan->id))
                                    <td style="white-space: nowrap;">
                                        <input name="bundles[{{ $keys }}][{{ $plan->id }}][monthly]" type="number" step="0.01" min="0" value="{{ $money($b?->monthly_price) }}" placeholder="aylık" style="{{ $cell }} width: 95px;">
                                        <input name="bundles[{{ $keys }}][{{ $plan->id }}][yearly]" type="number" step="0.01" min="0" value="{{ $money($b?->yearly_price) }}" placeholder="yıllık" style="{{ $cell }} width: 105px;">
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <button type="submit" class="btn" style="margin-top: 14px;">Birlikte Alım Fiyatlarını Kaydet</button>
            </form>

            <div style="margin-top: 14px; display: flex; gap: 8px; flex-wrap: wrap;">
                @foreach ($bundles as $keys => $byPlan)
                    <form method="POST" action="{{ route('panel.plans.bundles.destroy') }}" onsubmit="return confirm('Bu kombinasyon silinsin mi?');">
                        @csrf @method('DELETE')
                        <input type="hidden" name="product_keys" value="{{ $keys }}">
                        <button type="submit" class="btn ghost" style="padding: 5px 10px; font-size: 13px;">× {{ collect(explode(',', $keys))->map(fn ($k) => $products->firstWhere('key', $k)?->name ?? $k)->implode(' + ') }}</button>
                    </form>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('panel.plans.bundles.store') }}" style="margin-top: 20px; padding-top: 16px; border-top: 1px solid var(--line); display: flex; gap: 16px; align-items: center; flex-wrap: wrap;">
            @csrf
            <strong>Yeni kombinasyon:</strong>
            @foreach ($products as $product)
                <label style="display: flex; gap: 6px; align-items: center; font-weight: 400; margin: 0;">
                    <input type="checkbox" name="products[]" value="{{ $product->key }}"> {{ $product->name }}
                </label>
            @endforeach
            <button type="submit" class="btn accent">Ekle</button>
        </form>
    </div>
@endsection
