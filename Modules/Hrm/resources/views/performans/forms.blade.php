@extends('hrm::layout')

@section('title', 'Değerlendirme formları')

@section('hrm')
    <div class="head"><h1>Değerlendirme formları</h1></div>
    @include('hrm::performans.tabs')

    <div class="card">
        <h2>Form oluştur</h2>
        <form method="POST" action="{{ route('hrm.performans.forms.store') }}">
            @csrf
            <div style="display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 10px;">
                <label>Ad<br><input type="text" name="name" required maxlength="120"></label>
                <label>Açıklama<br><input type="text" name="description" maxlength="500" style="width: 300px;"></label>
            </div>
            <label style="display: block; margin-bottom: 10px;">Maddeler / yetkinlikler (her satıra bir madde)<br><textarea name="items" rows="6" required maxlength="5000" style="width: 100%; max-width: 560px;" placeholder="İş kalitesi&#10;Takım çalışması&#10;İletişim"></textarea></label>
            <button type="submit" class="btn accent">Oluştur</button>
        </form>
        <p class="muted" style="font-size: 13px; margin-bottom: 0;">Her madde 1–5 arasında puanlanır.</p>
    </div>

    @foreach ($forms as $f)
        <div class="card">
            <h2>{{ $f->name }} @unless ($f->is_active)<span class="pill disabled">Pasif</span>@endunless</h2>
            <ol>@foreach ($f->items as $i)<li>{{ $i->title }}</li>@endforeach</ol>
            <form method="POST" action="{{ route('hrm.performans.forms.items', ['id' => $f->id]) }}" style="display: flex; gap: 8px; align-items: start; margin: 0 0 8px;">
                @csrf
                <textarea name="items" rows="2" required maxlength="5000" placeholder="Eklenecek maddeler (her satıra bir madde)" style="width: 320px;"></textarea>
                <button type="submit" class="btn small">Madde ekle</button>
            </form>
            <form method="POST" action="{{ route('hrm.performans.forms.toggle', ['id' => $f->id]) }}" class="inline">@csrf @method('PUT')<button type="submit" class="btn small ghost">{{ $f->is_active ? 'Pasif yap' : 'Aktif yap' }}</button></form>
        </div>
    @endforeach
@endsection
