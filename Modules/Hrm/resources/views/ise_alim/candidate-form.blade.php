@extends('hrm::layout')

@section('title', $candidate ? 'Adayı düzenle' : 'Aday ekle')

@section('hrm')
    <div class="head"><h1>{{ $candidate ? 'Adayı düzenle' : 'Aday ekle' }}</h1></div>
    @include('hrm::ise_alim.tabs')

    <div class="card" style="max-width: 760px;">
        <form method="POST" enctype="multipart/form-data" action="{{ $candidate ? route('hrm.ise_alim.candidates.update', ['id' => $candidate->id]) : route('hrm.ise_alim.candidates.store') }}">
            @csrf
            @if ($candidate) @method('PUT') @endif
            @php($v = fn ($k) => old($k, $candidate?->{$k}))
            <div style="display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 12px;">
                <label>Ad<br><input type="text" name="first_name" value="{{ $v('first_name') }}" required maxlength="80"></label>
                <label>Soyad<br><input type="text" name="last_name" value="{{ $v('last_name') }}" required maxlength="80"></label>
                <label>E-posta<br><input type="email" name="email" value="{{ $v('email') }}" maxlength="191"></label>
                <label>Telefon<br><input type="text" name="phone" value="{{ $v('phone') }}" maxlength="30"></label>
                <label>Başvuru kaynağı<br><input type="text" name="source" value="{{ $v('source') }}" maxlength="60" placeholder="LinkedIn, referans…"></label>
                <label>Değerlendirme (1-5)<br><input type="number" name="rating" value="{{ $v('rating') }}" min="1" max="5" style="width: 90px;"></label>
            </div>
            @if (! $candidate)
                <div style="display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 12px;">
                    <label>Başvurduğu ilan<br><select name="posting_id"><option value="">Aday havuzu (ilansız)</option>@foreach ($postings as $p)<option value="{{ $p->id }}" @selected((int) old('posting_id') === $p->id)>{{ $p->title }}</option>@endforeach</select></label>
                    <label>Başvuru tarihi<br><input type="date" name="applied_at" value="{{ old('applied_at', now()->toDateString()) }}" style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                    <label>Özgeçmiş<br><input type="file" name="resume"></label>
                </div>
            @endif
            <label style="display: block; margin-bottom: 12px;">Deneyim<br><textarea name="experience" rows="4" maxlength="5000" style="width: 100%;">{{ $v('experience') }}</textarea></label>
            <label style="display: block; margin-bottom: 12px;">Eğitim<br><textarea name="education" rows="3" maxlength="5000" style="width: 100%;">{{ $v('education') }}</textarea></label>
            <label style="display: block; margin-bottom: 12px;">Yetkinlikler<br><textarea name="skills" rows="2" maxlength="2000" style="width: 100%;">{{ $v('skills') }}</textarea></label>
            @if ($poolOn)<label style="display: block; margin-bottom: 12px;">Etiketler (virgülle)<br><input type="text" name="tags" value="{{ $v('tags') }}" maxlength="255" style="width: 100%;"></label>@endif
            <label style="display: block; margin-bottom: 14px;">Aday notları<br><textarea name="notes" rows="3" maxlength="5000" style="width: 100%;">{{ $v('notes') }}</textarea></label>
            <button type="submit" class="btn accent">Kaydet</button>
            <a href="{{ $candidate ? route('hrm.ise_alim.candidates.show', ['id' => $candidate->id]) : route('hrm.ise_alim.candidates.index') }}" class="btn ghost">Vazgeç</a>
        </form>
    </div>
@endsection
