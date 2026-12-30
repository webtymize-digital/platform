@extends('projects::layout')

@section('title', 'Kanboard Aktarımı')

@section('projects')
    <div class="head"><h1>Kanboard Aktarımı</h1></div>

    @if ($errors->any())
        <div class="alert" style="background:#fbe7e5;color:var(--danger);">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="card" style="max-width: 720px;">
        <h2>Aktarım dosyasını yükleyin</h2>
        <p class="muted">Kanboard'dan hazırlanan aktarım dosyasını (<code>kanboard-aktarim.json</code>) seçin. Dosya yüklenince önce bir önizleme görürsünüz; hiçbir şey siz onaylamadan aktarılmaz.</p>
        <ul class="muted" style="font-size:14px;line-height:1.7;">
            <li>Projeler, sütunlar, görevler, alt görevler, yorumlar, etiketler ve tarihler aktarılır.</li>
            <li>Kişiler e-posta adresine göre eşleşir. Eşleşmeyen kişilerin adı yorum ve görevde metin olarak saklanır.</li>
            <li>Ek dosyaların içeriği aktarılmaz; dosya adları görevde "Eski ekler" olarak görünür.</li>
            <li>Aynı dosyayı tekrar yüklerseniz kayıtlar çiftlenmez, yalnızca eksikler eklenir.</li>
        </ul>
        <form method="POST" action="{{ route('projects.import.upload') }}" enctype="multipart/form-data">
            @csrf
            <input type="file" name="file" accept=".json,application/json" required>
            <button class="btn accent" type="submit">Yükle ve Önizle</button>
        </form>
    </div>
@endsection
