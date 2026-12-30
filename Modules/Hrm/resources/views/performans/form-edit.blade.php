@extends('hrm::layout')

@section('title', $form->displayName().' · Göstergeleri Düzenle')

@section('hrm')
    <style>
        .kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 18px; margin-bottom: 18px; }
        .kpi-grid label, .kpi-field { display: flex; flex-direction: column; gap: 6px; }
        .kpi-grid textarea, .kpi-field input { width: 100%; box-sizing: border-box; }
        .kpi-field { margin-bottom: 18px; max-width: 560px; }
        .kpi-hint { font-size: 12px; color: #6b6b7b; }
    </style>
    <div class="head"><h1>{{ $form->displayName() }} · Göstergeleri Düzenle</h1></div>
    @include('hrm::performans.tabs')

    <div class="card">
        <form method="POST" action="{{ route('hrm.performans.indicators.update', ['id' => $form->id]) }}">
            @csrf @method('PUT')
            <div class="kpi-field">
                <label for="kpi-desc">Açıklama</label>
                <input type="text" name="description" id="kpi-desc" maxlength="500" value="{{ old('description', $form->description) }}">
            </div>
            <h3 style="margin: 4px 0 10px; font-size: 15px;">Anahtar Performans Göstergeleri</h3>
            <div class="kpi-grid">
                <label>Öz değerlendirme<textarea name="self_items" rows="9" maxlength="5000">{{ old('self_items', $selfText) }}</textarea><span class="kpi-hint">Her satıra bir gösterge. Silinen göstergenin geçmiş puanları raporlarda korunur.</span></label>
                <label>Yönetici değerlendirmesi<textarea name="manager_items" rows="9" maxlength="5000">{{ old('manager_items', $managerText) }}</textarea><span class="kpi-hint">Her satıra bir gösterge.</span></label>
            </div>
            <button type="submit" class="btn accent">Kaydet</button>
            <a href="{{ route('hrm.performans.indicators') }}" class="btn ghost">Vazgeç</a>
        </form>
    </div>
@endsection
