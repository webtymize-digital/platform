@extends('admin.layout')

@section('title', 'Kapasite paketleri')

@php($cell = 'padding: 7px 9px; border: 1px solid #d6d6dc; border-radius: 8px; font-size: 14px; width: 100%;')

@section('content')
    <div class="head">
        <h1>Kapasite paketleri</h1>
        <span class="muted">Fiyatlar ürün başınadır, TL ve KDV hariç. Firmanın tutarı = paket fiyatı × aktif ürün sayısı.</span>
    </div>

    @if ($errors->any())
        <div class="alert" style="background:#fbe7e5;color:var(--danger);">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="card" style="padding: 8px 22px;">
        <table>
            <thead><tr><th>Kullanıcı aralığı</th><th>Aylık (ürün başına)</th><th>Yıllık (ürün başına)</th><th>Durum</th><th></th></tr></thead>
            <tbody>
                @forelse ($tiers as $tier)
                    @php($f = 'tier-'.$tier->id)
                    <tr>
                        <td style="white-space: nowrap;">
                            <input form="{{ $f }}" name="min_users" type="number" min="1" value="{{ $tier->min_users }}" style="{{ $cell }} width: 80px;"> –
                            <input form="{{ $f }}" name="max_users" type="number" min="1" value="{{ $tier->max_users }}" style="{{ $cell }} width: 80px;">
                        </td>
                        <td><input form="{{ $f }}" name="monthly_price" type="number" step="0.01" min="0" value="{{ $tier->monthly_price }}" style="{{ $cell }}"></td>
                        <td><input form="{{ $f }}" name="yearly_price" type="number" step="0.01" min="0" value="{{ $tier->yearly_price }}" style="{{ $cell }}"></td>
                        <td><span class="pill {{ $tier->is_active ? 'active' : 'suspended' }}">{{ $tier->is_active ? 'Satışta' : 'Kapalı' }}</span></td>
                        <td style="text-align: right; white-space: nowrap;">
                            <form id="{{ $f }}" method="POST" action="{{ route('panel.capacity.update', $tier) }}" style="display: inline;">
                                @csrf @method('PUT')
                                <button type="submit" class="btn ghost" style="padding: 6px 12px;">Kaydet</button>
                            </form>
                            <form method="POST" action="{{ route('panel.capacity.toggle', $tier) }}" style="display: inline;">
                                @csrf
                                <button type="submit" class="btn ghost" style="padding: 6px 12px;">{{ $tier->is_active ? 'Satıştan kaldır' : 'Satışa aç' }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted">Henüz paket yok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card">
        <h2>Yeni paket</h2>
        <form method="POST" action="{{ route('panel.capacity.store') }}" style="display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap;">
            @csrf
            <div><label>Alt sınır</label><input name="min_users" type="number" min="1" value="{{ old('min_users') }}" required style="{{ $cell }} width: 110px;"></div>
            <div><label>Üst sınır</label><input name="max_users" type="number" min="1" value="{{ old('max_users') }}" required style="{{ $cell }} width: 110px;"></div>
            <div><label>Aylık fiyat (₺)</label><input name="monthly_price" type="number" step="0.01" min="0" value="{{ old('monthly_price') }}" required style="{{ $cell }} width: 150px;"></div>
            <div><label>Yıllık fiyat (₺)</label><input name="yearly_price" type="number" step="0.01" min="0" value="{{ old('yearly_price') }}" required style="{{ $cell }} width: 150px;"></div>
            <button type="submit" class="btn accent">Ekle</button>
        </form>
        <p class="hint" style="margin-top: 12px;">Satıştaki paketlerin aralıkları çakışamaz. Satıştan kaldırılan paket mevcut abonelikleri etkilemez.</p>
    </div>
@endsection
