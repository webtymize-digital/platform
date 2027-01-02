@extends('crm::layout')

@section('title', 'E-posta Şablonları')

@section('crm')
    <div class="head"><h1>Ayarlar</h1></div>
    <div class="cr-toolbar">
        @foreach (\Modules\Crm\Models\CrmOption::TYPES as $k => $l)<a class="btn ghost" href="{{ route('crm.settings.index', ['tur' => $k]) }}">{{ $l }}</a>@endforeach
        <a class="btn ghost" href="{{ route('crm.pipelines.index') }}">Satış hatları</a>
        <a class="btn accent" href="{{ route('crm.templates.index') }}">E-posta şablonları</a>
    </div>
    @if ($errors->any())<div class="alert" style="background:#fbe7e5;color:var(--danger);">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <div class="card cr-form" style="max-width: 860px;">
        <h2>Yeni şablon</h2>
        <p class="muted" style="font-size:13px;margin:0;">Metinde {ad}, {soyad}, {sirket} ve {gonderen} kullanılabilir; gönderirken kayıttaki bilgilerle doldurulur.</p>
        <form method="POST" action="{{ route('crm.templates.store') }}">
            @csrf
            <label>Şablon adı<input type="text" name="name" required maxlength="120"></label>
            <label>Konu<input type="text" name="subject" required maxlength="200"></label>
            <label>Mesaj<textarea name="body" rows="5" required maxlength="10000"></textarea></label>
            <div class="cr-actions"><button class="btn accent" type="submit">Ekle</button></div>
        </form>
    </div>

    @foreach ($templates as $t)
        <div class="card cr-form" style="max-width: 860px;">
            <form method="POST" action="{{ route('crm.templates.update', $t->id) }}">
                @csrf @method('PUT')
                <label>Şablon adı<input type="text" name="name" value="{{ $t->name }}" required maxlength="120"></label>
                <label>Konu<input type="text" name="subject" value="{{ $t->subject }}" required maxlength="200"></label>
                <label>Mesaj<textarea name="body" rows="5" required maxlength="10000">{{ $t->body }}</textarea></label>
                <div class="cr-actions">
                    <button class="btn small accent" type="submit">Kaydet</button>
                    <button class="btn small" type="submit" form="delt{{ $t->id }}" style="color:var(--danger);" onclick="return confirm('Şablon silinsin mi?')">Sil</button>
                </div>
            </form>
            <form id="delt{{ $t->id }}" method="POST" action="{{ route('crm.templates.destroy', $t->id) }}" style="display:none;">@csrf @method('DELETE')</form>
        </div>
    @endforeach
    @if ($templates->isEmpty())<div class="card cr-empty" style="max-width:860px;">Henüz şablon yok.</div>@endif
@endsection
