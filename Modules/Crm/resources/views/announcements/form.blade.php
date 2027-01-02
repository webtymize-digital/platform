@extends('crm::layout')

@section('title', $a ? 'Duyuruyu Düzenle' : 'Yeni Duyuru')

@section('crm')
    <div class="head"><h1>{{ $a ? 'Duyuruyu Düzenle' : 'Yeni Duyuru' }}</h1></div>
    <div class="card" style="max-width:760px;">
        @if ($errors->any())<div class="flash error" style="margin-bottom:12px;">{{ $errors->first() }}</div>@endif
        <form method="POST" action="{{ $a ? route('crm.announcements.update', $a->id) : route('crm.announcements.store') }}" enctype="multipart/form-data" style="display:grid;gap:12px;">
            @csrf
            @if ($a) @method('PUT') @endif
            <label>Başlık<br><input type="text" name="title" value="{{ old('title', $a?->title) }}" maxlength="150" required style="width:100%;"></label>
            <label>İçerik<br><textarea name="body" rows="8" maxlength="10000" required style="width:100%;">{{ old('body', $a?->body) }}</textarea></label>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;">
                <label>Yayın tarihi (boşsa hemen)<br><input type="datetime-local" name="publish_at" value="{{ old('publish_at', $a?->publish_at->timezone('Europe/Istanbul')->format('Y-m-d\TH:i')) }}"></label>
                <label>Son görüntülenme (isteğe bağlı)<br><input type="datetime-local" name="expires_at" value="{{ old('expires_at', $a?->expires_at?->timezone('Europe/Istanbul')->format('Y-m-d\TH:i')) }}"></label>
            </div>
            <label>Görsel (jpg, png, webp; en çok 5 MB)<br><input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
            @if ($a && $a->image_file_id)<label style="display:flex;gap:6px;align-items:center;"><input type="checkbox" name="remove_image" value="1"> Mevcut görseli kaldır</label>@endif
            <p class="muted" style="font-size:12px;margin:0;">Duyuru yayına girince bütün CRM kullanıcılarına bildirim gider.</p>
            <div style="display:flex;gap:8px;"><button class="btn accent" type="submit">Kaydet</button><a class="btn ghost" href="{{ route('crm.announcements.manage') }}">Vazgeç</a></div>
        </form>
    </div>
@endsection
