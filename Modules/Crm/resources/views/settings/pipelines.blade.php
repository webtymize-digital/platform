@extends('crm::layout')

@section('title', 'Satış Hatları')

@section('crm')
    <div class="head"><h1>Ayarlar</h1></div>
    <div class="cr-toolbar">
        @foreach (\Modules\Crm\Models\CrmOption::TYPES as $k => $l)<a class="btn ghost" href="{{ route('crm.settings.index', ['tur' => $k]) }}">{{ $l }}</a>@endforeach
        <a class="btn accent" href="{{ route('crm.pipelines.index') }}">Satış hatları</a>
        <a class="btn ghost" href="{{ route('crm.templates.index') }}">E-posta şablonları</a>
    </div>
    @if ($errors->any())<div class="alert" style="background:#fbe7e5;color:var(--danger);">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <div class="card" style="max-width: 860px;">
        <h2>Yeni satış hattı</h2>
        <form method="POST" action="{{ route('crm.pipelines.store') }}" class="cr-toolbar">@csrf<input type="text" name="name" maxlength="120" required placeholder="Hat adı" style="flex:1 1 220px;"><button class="btn accent" type="submit">Ekle</button></form>
    </div>

    @foreach ($pipelines as $p)
        <div class="card" style="max-width: 860px;">
            <form method="POST" action="{{ route('crm.pipelines.update', $p->id) }}" class="cr-toolbar">
                @csrf @method('PUT')
                <input type="text" name="name" value="{{ $p->name }}" maxlength="120" required style="flex:1 1 220px;font-weight:700;">
                <label style="font-size:13px;"><input type="checkbox" name="is_default" value="1" @checked($p->is_default)> Varsayılan</label>
                <button class="btn small" type="submit">Kaydet</button>
                <button class="btn small" type="submit" form="delp{{ $p->id }}" style="color:var(--danger);" onclick="return confirm('Satış hattı silinsin mi?')">Sil</button>
            </form>
            <form id="delp{{ $p->id }}" method="POST" action="{{ route('crm.pipelines.destroy', $p->id) }}" style="display:none;">@csrf @method('DELETE')</form>

            <table class="cr-table" style="margin-top:8px;">
                <thead><tr><th style="width:70px;">Sıra</th><th>Aşama</th><th>Tür</th><th>Fırsat</th><th></th></tr></thead>
                <tbody>
                @foreach ($p->stages as $s)
                    <tr>
                        <td><form method="POST" action="{{ route('crm.pipelines.stages.update', $s->id) }}" id="st{{ $s->id }}">@csrf @method('PUT')</form><input type="text" name="position" value="{{ $s->position }}" form="st{{ $s->id }}" style="width:56px;padding:6px;border:1px solid #d6d6dc;border-radius:8px;"></td>
                        <td><input type="text" name="name" value="{{ $s->name }}" form="st{{ $s->id }}" maxlength="120" required style="width:100%;padding:6px 8px;border:1px solid #d6d6dc;border-radius:8px;"></td>
                        <td><select name="kind" form="st{{ $s->id }}" style="padding:6px;border:1px solid #d6d6dc;border-radius:8px;">@foreach ($kinds as $k => $l)<option value="{{ $k }}" @selected($s->kind === $k)>{{ $l }}</option>@endforeach</select></td>
                        <td>{{ $stageCounts[$s->id] ?? 0 }}</td>
                        <td style="white-space:nowrap;">
                            <button class="btn small" type="submit" form="st{{ $s->id }}">Kaydet</button>
                            <button class="btn small" type="submit" form="dst{{ $s->id }}" style="color:var(--danger);" onclick="return confirm('Aşama silinsin mi?')">Sil</button>
                            <form id="dst{{ $s->id }}" method="POST" action="{{ route('crm.pipelines.stages.destroy', $s->id) }}" style="display:none;">@csrf @method('DELETE')</form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <form method="POST" action="{{ route('crm.pipelines.stages.store', $p->id) }}" class="cr-toolbar" style="margin-top:12px;">
                @csrf
                <input type="text" name="name" maxlength="120" required placeholder="Yeni aşama" style="flex:1 1 200px;">
                <select name="kind">@foreach ($kinds as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                <button class="btn small" type="submit">Aşama Ekle</button>
            </form>
        </div>
    @endforeach
@endsection
