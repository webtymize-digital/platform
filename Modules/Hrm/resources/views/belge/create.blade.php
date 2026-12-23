@extends('hrm::layout')

@section('title', 'Belge yükle')

@section('hrm')
    <div class="head"><h1>Belge yükle</h1></div>
    @include('hrm::belge.tabs')

    <div class="card">
        <form method="POST" action="{{ route('hrm.belge.store') }}" enctype="multipart/form-data">
            @csrf
            <label>Personel<br>
                <select name="employee_id" required>
                    <option value="">Seçin</option>
                    @foreach ($employees as $e)
                        <option value="{{ $e->id }}" @selected((int) old('employee_id', $selected) === $e->id)>{{ $e->fullName() }} ({{ $e->employee_number }})</option>
                    @endforeach
                </select>
            </label>
            <label>Kategori<br>
                <select name="category_id" required>
                    <option value="">Seçin</option>
                    @foreach ($categories as $c)
                        <option value="{{ $c->id }}" @selected((int) old('category_id') === $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Başlık{{ $bulk ? ' (boş bırakılırsa dosya adı)' : '' }}<br><input type="text" name="title" value="{{ old('title') }}" maxlength="150" {{ $bulk ? '' : 'required' }}></label>
            <label>Açıklama<br><input type="text" name="description" value="{{ old('description') }}" maxlength="500"></label>
            @if ($validityOn)
                <div style="display: flex; gap: 12px; flex-wrap: wrap;">
                    <label>Veriliş tarihi<br><input type="date" name="issued_at" value="{{ old('issued_at') }}"></label>
                    <label>Geçerlilik bitişi<br><input type="date" name="expires_at" value="{{ old('expires_at') }}"></label>
                    <label>Yenileme tarihi<br><input type="date" name="renew_at" value="{{ old('renew_at') }}"></label>
                </div>
            @endif
            @if ($bulk)
                <label>Dosyalar (en fazla 20, her biri en çok 10 MB)<br><input type="file" name="files[]" multiple required></label>
            @else
                <label>Dosya (en çok 10 MB)<br><input type="file" name="file" required></label>
            @endif
            <button type="submit" class="btn accent">Yükle</button>
            <a href="{{ route('hrm.belge.index') }}" class="btn ghost">Vazgeç</a>
        </form>
    </div>
@endsection
