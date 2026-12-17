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
            <h2>Kapasite ve not</h2>
            <div class="row">
                <div class="field">
                    <label for="user_capacity">Kullanıcı kapasitesi</label>
                    <input id="user_capacity" name="user_capacity" type="number" min="1" max="10000" value="{{ old('user_capacity', $organization->user_capacity) }}" required>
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
