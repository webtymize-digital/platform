@extends('admin.layout')

@section('title', 'Abonelik · '.$organization->name)

@section('content')
    <div class="head">
        <div>
            <a href="{{ route('panel.organizations.edit', $organization) }}" class="muted" style="text-decoration: none;">← {{ $organization->name }}</a>
            <h1 style="margin-top: 6px;">Abonelik ve Ürünler</h1>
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
            <h2>Paket, Dönem ve Limitler</h2>
            <div class="row">
                <div class="field">
                    <label for="plan_id">Kapasite paketi</label>
                    <select id="plan_id" name="plan_id">
                        <option value="">Özel (limitleri elle gir)</option>
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->id }}" @selected((string) old('plan_id', $subscription?->plan_id) === (string) $plan->id)>{{ $plan->summary() }}{{ $plan->is_active ? '' : ' · satışta değil' }}</option>
                        @endforeach
                    </select>
                    @error('plan_id') <div class="err">{{ $message }}</div> @enderror
                    <div class="hint">Paket seçilirse kullanıcı ve depolama limiti paketten gelir. Paketler ve fiyatlar: Paketler menüsü.</div>
                </div>
                <div class="field">
                    <label for="billing_period">Ödeme dönemi</label>
                    <select id="billing_period" name="billing_period">
                        <option value="">Belirtilmedi</option>
                        @foreach (\App\Core\Subscriptions\Models\Subscription::PERIOD_LABELS as $value => $label)
                            <option value="{{ $value }}" @selected(old('billing_period', $subscription?->billing_period) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @if ($quote)
                        <div class="hint" style="margin-top: 8px;">
                            @if ($quote['complete'])
                                Tutar: <strong>{{ \App\Core\Subscriptions\Pricing::format($quote['total']) }}</strong> / {{ $quote['period'] === 'yearly' ? 'yıl' : 'ay' }} (KDV dahil)
                                @if ($quote['discount'] > 0) · birlikte alım indirimi {{ \App\Core\Subscriptions\Pricing::format($quote['discount']) }}@endif
                            @else
                                Bu paket ve dönem için bazı ürün fiyatları tanımlı değil.
                            @endif
                        </div>
                    @endif
                </div>
            </div>
            <div class="row">
                <div class="field">
                    <label for="user_capacity">Kullanıcı limiti (özel pakette)</label>
                    <input id="user_capacity" name="user_capacity" type="number" min="1" max="100000" value="{{ old('user_capacity', $organization->user_capacity) }}">
                    @error('user_capacity') <div class="err">{{ $message }}</div> @enderror
                    <div class="hint">Şu an {{ $usedSeats }} / {{ $organization->user_capacity }} kullanıcı.</div>
                </div>
                <div class="field">
                    <label for="storage_gb">Depolama GB (özel pakette)</label>
                    <input id="storage_gb" name="storage_gb" type="number" min="0.1" step="0.1" value="{{ old('storage_gb', round($organization->storage_mb / 1024, 1)) }}">
                    @error('storage_gb') <div class="err">{{ $message }}</div> @enderror
                    <div class="hint">Şu an {{ \App\Core\Subscriptions\Models\Plan::formatStorage((int) ceil($usedStorage / 1048576)) }} / {{ \App\Core\Subscriptions\Models\Plan::formatStorage($organization->storage_mb) }} kullanılıyor.</div>
                </div>
            </div>
            <div class="field">
                <label for="notes">Not (yalnızca panelde görünür)</label>
                <input id="notes" name="notes" type="text" value="{{ old('notes', $subscription?->notes) }}" maxlength="2000">
            </div>
            <button type="submit" class="btn">Kaydet</button>
        </div>
    </form>
@endsection
