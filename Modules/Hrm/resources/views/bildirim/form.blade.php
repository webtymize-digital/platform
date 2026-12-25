@extends('hrm::layout')

@section('title', $a ? 'Duyuruyu Düzenle' : 'Yeni Duyuru')

@section('hrm')
    <div class="head"><h1>{{ $a ? 'Duyuruyu Düzenle' : 'Yeni Duyuru' }}</h1></div>
    @include('hrm::bildirim.tabs')

    <div class="card">
        <form method="POST" action="{{ $a ? route('hrm.bildirim.update', ['id' => $a->id]) : route('hrm.bildirim.store') }}" enctype="multipart/form-data">
            @csrf
            @if ($a) @method('PUT') @endif
            <label>Başlık<br><input type="text" name="title" value="{{ old('title', $a?->title) }}" maxlength="150" required></label>
            <label>İçerik<br><textarea name="body" rows="8" maxlength="10000" required style="width: 100%;">{{ old('body', $a?->body) }}</textarea></label>
            <label>Hedef<br>
                <select name="department_id">
                    <option value="">Bütün personel</option>
                    @foreach ($departments as $d)
                        <option value="{{ $d->id }}" @selected((int) old('department_id', $a?->department_id) === $d->id)>{{ $d->name }}</option>
                    @endforeach
                </select>
            </label>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 0 22px; max-width: 720px;">
                <label>Yayın tarihi (boşsa hemen)<br><input type="datetime-local" name="publish_at" value="{{ old('publish_at', $a?->publish_at->format('Y-m-d\TH:i')) }}"></label>
                <label>Son görüntülenme<br><input type="datetime-local" name="expires_at" value="{{ old('expires_at', $a?->expires_at?->format('Y-m-d\TH:i')) }}"></label>
            </div>
            <label>Görsel (jpg, png, webp; en çok 5 MB)<br><input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
            @if ($a && $a->image_file_id)
                <label style="display: flex; gap: 6px; align-items: center;"><input type="checkbox" name="remove_image" value="1"> Mevcut görseli kaldır</label>
            @endif
            <div class="form-actions">
                <button type="submit" class="btn accent">Kaydet</button>
                <a href="{{ route('hrm.bildirim.manage') }}" class="btn ghost">Vazgeç</a>
            </div>
        </form>
    </div>
@endsection
