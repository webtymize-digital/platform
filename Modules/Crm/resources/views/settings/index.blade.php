@extends('crm::layout')

@section('title', 'Ayarlar')

@section('crm')
    <div class="head"><h1>Ayarlar</h1></div>
    <div class="cr-toolbar">
        @foreach ($types as $k => $l)<a class="btn {{ $type === $k ? 'accent' : 'ghost' }}" href="{{ route('crm.settings.index', ['tur' => $k]) }}">{{ $l }}</a>@endforeach
        <a class="btn ghost" href="{{ route('crm.pipelines.index') }}">Satış hatları</a>
        <a class="btn ghost" href="{{ route('crm.templates.index') }}">E-posta şablonları</a>
    </div>
    @if ($errors->any())<div class="alert" style="background:#fbe7e5;color:var(--danger);">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <p class="muted" style="font-size:13px;">Firma genel ayarları (logo, renkler vb.) için <a href="{{ route('settings.edit') }}">Genel Ayarlar</a> sayfasını kullanın.</p>
    <div class="card" style="max-width: 760px;">
        <h2>{{ $types[$type] }}</h2>
        <form method="POST" action="{{ route('crm.settings.store') }}" class="cr-toolbar">
            @csrf <input type="hidden" name="type" value="{{ $type }}">
            <input type="text" name="name" placeholder="Yeni değer" maxlength="120" required style="flex:1 1 220px;">
            <button class="btn accent" type="submit">Ekle</button>
        </form>
        @forelse ($options as $o)
            <form method="POST" action="{{ route('crm.settings.update', $o->id) }}" class="cr-toolbar" style="margin-bottom:8px;">
                @csrf @method('PUT')
                <input type="text" name="name" value="{{ $o->name }}" maxlength="120" required style="flex:1 1 220px;">
                <label style="font-size:13px;"><input type="checkbox" name="is_active" value="1" @checked($o->is_active)> Aktif</label>
                <button class="btn small" type="submit">Kaydet</button>
                <button class="btn small" type="submit" form="del{{ $o->id }}" style="color:var(--danger);" onclick="return confirm('Bu değer silinsin mi?')">Sil</button>
            </form>
            <form id="del{{ $o->id }}" method="POST" action="{{ route('crm.settings.destroy', $o->id) }}" style="display:none;">@csrf @method('DELETE')</form>
        @empty
            <div class="cr-empty">Henüz değer eklenmedi.</div>
        @endforelse
    </div>
@endsection
