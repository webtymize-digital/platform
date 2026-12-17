@extends('admin.layout')

@section('title', 'Abonelik · '.$organization->name)

@section('content')
    <div class="head">
        <div>
            <a href="{{ route('panel.organizations.edit', $organization) }}" class="muted" style="text-decoration: none;">← {{ $organization->name }}</a>
            <h1 style="margin-top: 6px;">Abonelik ve ürünler</h1>
        </div>
        <span class="muted">Kullanılan kapasite: <strong>{{ $usedSeats }} / {{ $organization->user_capacity }}</strong></span>
    </div>

    <form method="POST" action="{{ route('panel.subscriptions.update', $organization) }}">
        @csrf @method('PUT')

        <div class="card">
            <h2>Ürünler</h2>
            <table>
                <thead><tr><th>Ürün</th><th>Açık</th><th>Başlangıç</th><th>Bitiş (boş = süresiz)</th><th>Şu an</th></tr></thead>
                <tbody>
                    @foreach ($products as $product)
                        @php($item = $items->get($product->key))
                        @php($on = old("items.{$product->key}.enabled", $item && $item->status === 'active'))
                        <tr>
                            <td><strong>{{ $product->name }}</strong></td>
                            <td>
                                <input type="hidden" name="items[{{ $product->key }}][enabled]" value="0">
                                <input type="checkbox" name="items[{{ $product->key }}][enabled]" value="1" @checked($on) style="width: 18px; height: 18px;">
                            </td>
                            <td>
                                <input type="date" name="items[{{ $product->key }}][starts_at]"
                                       value="{{ old("items.{$product->key}.starts_at", $item?->starts_at?->format('Y-m-d') ?? now()->format('Y-m-d')) }}"
                                       style="padding: 8px; border: 1px solid #d6d6dc; border-radius: 8px;">
                                @error("items.{$product->key}.starts_at") <div class="err">{{ $message }}</div> @enderror
                            </td>
                            <td>
                                <input type="date" name="items[{{ $product->key }}][ends_at]"
                                       value="{{ old("items.{$product->key}.ends_at", $item?->ends_at?->format('Y-m-d')) }}"
                                       style="padding: 8px; border: 1px solid #d6d6dc; border-radius: 8px;">
                                @error("items.{$product->key}.ends_at") <div class="err">{{ $message }}</div> @enderror
                            </td>
                            <td>
                                @if (in_array($product->key, $activeKeys, true))
                                    <span class="pill active">Kullanılabilir</span>
                                @elseif ($item && $item->status === 'active')
                                    <span class="pill suspended">Süre dışında</span>
                                @else
                                    <span class="muted">Kapalı</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="hint" style="margin-top: 12px;">Bir ürünün süresi dolar ya da kapatılırsa yalnızca o ürüne erişim kapanır; diğer ürünler çalışmaya devam eder, veriler silinmez.</p>
        </div>

        <div class="card">
            <h2>Kapasite, paket ve not</h2>
            <div class="row">
                <div class="field">
                    <label for="capacity_tier_id">Kapasite paketi</label>
                    <select id="capacity_tier_id" name="capacity_tier_id">
                        <option value="">Paket yok (kapasiteyi elle gir)</option>
                        @foreach ($tiers as $tier)
                            <option value="{{ $tier->id }}" @selected((string) old('capacity_tier_id', $subscription?->capacity_tier_id) === (string) $tier->id)>
                                {{ $tier->label() }} · aylık {{ \App\Core\Subscriptions\Models\CapacityTier::formatPrice((float) $tier->monthly_price) }} / yıllık {{ \App\Core\Subscriptions\Models\CapacityTier::formatPrice((float) $tier->yearly_price) }} (ürün başına){{ $tier->is_active ? '' : ' · satışta değil' }}
                            </option>
                        @endforeach
                    </select>
                    @error('capacity_tier_id') <div class="err">{{ $message }}</div> @enderror
                    <div class="hint">Paket seçilirse kapasite paketin üst sınırı olur. Paketler: Kapasite paketleri menüsü.</div>
                </div>
                <div class="field">
                    <label for="billing_period">Ödeme dönemi</label>
                    <select id="billing_period" name="billing_period">
                        <option value="">Belirtilmedi</option>
                        @foreach (\App\Core\Subscriptions\Models\Subscription::PERIOD_LABELS as $value => $label)
                            <option value="{{ $value }}" @selected(old('billing_period', $subscription?->billing_period) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @if ($subscription && ($estimate = $subscription->estimatedPrice(count($activeKeys))) !== null)
                        <div class="hint">Tahmini tutar: <strong>{{ \App\Core\Subscriptions\Models\CapacityTier::formatPrice($estimate) }}</strong> / {{ $subscription->billing_period === 'yearly' ? 'yıl' : 'ay' }} ({{ count($activeKeys) }} aktif ürün, KDV hariç)</div>
                    @endif
                </div>
            </div>
            <div class="row">
                <div class="field">
                    <label for="user_capacity">Kullanıcı kapasitesi (paket yoksa)</label>
                    <input id="user_capacity" name="user_capacity" type="number" min="1" max="100000" value="{{ old('user_capacity', $organization->user_capacity) }}">
                    @error('user_capacity') <div class="err">{{ $message }}</div> @enderror
                    <div class="hint">Tüm ürünler bu kapasiteyi paylaşır. Sayılan kullanıcı: en az bir aktif ürüne erişimi olan aktif üye.</div>
                </div>
                <div class="field">
                    <label for="notes">Not (yalnızca panelde görünür)</label>
                    <input id="notes" name="notes" type="text" value="{{ old('notes', $subscription?->notes) }}" maxlength="2000">
                </div>
            </div>
            <button type="submit" class="btn">Kaydet</button>
        </div>
    </form>
@endsection
