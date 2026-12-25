@extends('hrm::layout')

@section('title', $training->exists ? 'Eğitimi Düzenle' : 'Eğitim Ekle')

@section('hrm')
    <div class="head"><h1>{{ $training->exists ? 'Eğitimi Düzenle' : 'Eğitim Ekle' }}</h1></div>
    @include('hrm::egitim.tabs')

    <div class="card" style="max-width: 760px;">
        <form method="POST" action="{{ $training->exists ? route('hrm.egitim.update', ['id' => $training->id]) : route('hrm.egitim.store') }}">
            @csrf
            @if ($training->exists) @method('PUT') @endif
            <label style="display: block; margin-bottom: 12px;">Eğitim adı<br><input type="text" name="title" value="{{ old('title', $training->title) }}" required maxlength="160" style="width: 100%;"></label>
            <div style="display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 12px;">
                <label>Kategori<br><select name="category_id"><option value="">—</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected((int) old('category_id', $training->category_id) === $c->id)>{{ $c->name }}</option>@endforeach</select></label>
                <label>Tarih<br><input type="date" name="start_date" value="{{ old('start_date', $training->start_date?->format('Y-m-d')) }}" required style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                <label>Saat<br><input type="time" name="start_time" value="{{ old('start_time', $training->start_time) }}" style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                <label>Süre (saat)<br><input type="number" step="0.5" min="0.5" name="duration_hours" value="{{ old('duration_hours', $training->duration_hours) }}" style="width: 110px;"></label>
                <label>Yer<br><input type="text" name="location" value="{{ old('location', $training->location) }}" maxlength="160"></label>
            </div>
            <label style="display: block; margin-bottom: 12px;">Açıklama<br><textarea name="description" rows="4" maxlength="5000" style="width: 100%;">{{ old('description', $training->description) }}</textarea></label>
            <div style="display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 12px;">
                <label>Eğitmen türü<br><select name="trainer_type"><option value="internal" @selected(old('trainer_type', $training->trainer_type) === 'internal')>Kurum içi</option><option value="external" @selected(old('trainer_type', $training->trainer_type) === 'external')>Kurum dışı</option></select></label>
                <label>Eğitmen adı<br><input type="text" name="trainer_name" value="{{ old('trainer_name', $training->trainer_name) }}" maxlength="120"></label>
                <label style="display: flex; gap: 6px; align-items: end;"><input type="checkbox" name="is_mandatory" value="1" @checked(old('is_mandatory', $training->is_mandatory))> Zorunlu eğitim</label>
            </div>
            <label style="display: block; margin-bottom: 14px;">Eğitmen bilgileri (firma, iletişim, not)<br><textarea name="trainer_info" rows="2" maxlength="2000" style="width: 100%;">{{ old('trainer_info', $training->trainer_info) }}</textarea></label>
            <button type="submit" class="btn accent">Kaydet</button>
            <a href="{{ $training->exists ? route('hrm.egitim.show', ['id' => $training->id]) : route('hrm.egitim.index') }}" class="btn ghost">Vazgeç</a>
        </form>
    </div>
@endsection
