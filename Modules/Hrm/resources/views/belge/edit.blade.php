@extends('hrm::layout')

@section('title', 'Belgeyi düzenle')

@section('hrm')
    <div class="head"><h1>Belgeyi düzenle</h1></div>
    @include('hrm::belge.tabs')

    <div class="card">
        <p class="muted">{{ $doc->employee->fullName() }}</p>
        <form method="POST" action="{{ route('hrm.belge.update', ['id' => $doc->id]) }}">
            @csrf @method('PUT')
            <label>Kategori<br>
                <select name="category_id" required>
                    @if (! $categories->contains('id', $doc->category_id))
                        <option value="{{ $doc->category_id }}" selected>{{ $doc->category->name }}</option>
                    @endif
                    @foreach ($categories as $c)
                        <option value="{{ $c->id }}" @selected((int) old('category_id', $doc->category_id) === $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Başlık<br><input type="text" name="title" value="{{ old('title', $doc->title) }}" maxlength="150" required></label>
            <label>Açıklama<br><input type="text" name="description" value="{{ old('description', $doc->description) }}" maxlength="500"></label>
            @if ($validityOn)
                <div style="display: flex; gap: 12px; flex-wrap: wrap;">
                    <label>Veriliş tarihi<br><input type="date" name="issued_at" value="{{ old('issued_at', $doc->issued_at?->toDateString()) }}"></label>
                    <label>Geçerlilik bitişi<br><input type="date" name="expires_at" value="{{ old('expires_at', $doc->expires_at?->toDateString()) }}"></label>
                    <label>Yenileme tarihi<br><input type="date" name="renew_at" value="{{ old('renew_at', $doc->renew_at?->toDateString()) }}"></label>
                </div>
            @endif
            <button type="submit" class="btn accent">Kaydet</button>
            <a href="{{ route('hrm.belge.show', ['id' => $doc->id]) }}" class="btn ghost">Vazgeç</a>
        </form>
    </div>
@endsection
