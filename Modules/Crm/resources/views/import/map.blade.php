@extends('crm::layout')

@section('title', 'İçe Aktarma · Eşleştirme')

@section('crm')
    <div class="head"><h1>{{ $label }} · Sütun eşleştirme</h1><a class="btn ghost" href="{{ route('crm.import.index', ['tur' => $tur]) }}">Vazgeç</a></div>

    <form method="POST" action="{{ route('crm.import.run', $token) }}">
        @csrf
        <input type="hidden" name="tur" value="{{ $tur }}">
        <div class="card" style="margin-bottom:14px;">
            <p style="margin-top:0;"><b>{{ number_format($count, 0, ',', '.') }}</b> satır bulundu. Her sütunun hangi alana gideceğini seçin; aktarılmasını istemediğiniz sütunları "Aktarma" bırakın. Zorunlu alan: <b>{{ $requires }}</b>.</p>
            @error('map')<div class="flash error" style="margin-bottom:10px;">{{ $message }}</div>@enderror
            <div style="overflow-x:auto;">
                <table class="cr-table">
                    <thead><tr><th>Dosyadaki sütun</th><th>Örnek değerler</th><th>Aktarılacak alan</th></tr></thead>
                    <tbody>
                    @foreach ($header as $i => $h)
                        <tr>
                            <td><b>{{ $h !== '' ? $h : '(başlıksız)' }}</b></td>
                            <td class="muted" style="font-size:12px;max-width:320px;">{{ collect($sample)->map(fn ($r) => \Illuminate\Support\Str::limit($r[$i] ?? '', 30))->filter()->implode(' · ') }}</td>
                            <td>
                                <select name="map[{{ $i }}]">
                                    <option value="">— Aktarma —</option>
                                    @foreach ($fields as $k => $l)<option value="{{ $k }}" @selected(($map[$i] ?? null) === $k)>{{ $l }}</option>@endforeach
                                </select>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card" style="margin-bottom:14px;display:grid;gap:12px;max-width:760px;">
            <h2 style="margin:0;">Seçenekler</h2>
            <label>Aynı kayıt zaten varsa
                <select name="dup">
                    <option value="skip" @selected(old('dup', 'skip') === 'skip')>Atla (mükerrerleri ekleme) — önerilen</option>
                    <option value="add" @selected(old('dup') === 'add')>Yine de ekle</option>
                </select>
            </label>
            <div class="muted" style="font-size:12px;margin-top:-6px;">@if ($tur === 'companies')Şirket adı aynıysa mükerrer sayılır.@elseif ($tur === 'opportunities')Aynı hatta, aynı ad ve aynı şirketle kayıt varsa mükerrer sayılır.@else E-posta ya da ad-soyad aynıysa mükerrer sayılır.@endif</div>
            @if (in_array($tur, ['contacts', 'opportunities'], true))
                <label style="display:flex;gap:8px;align-items:center;"><input type="checkbox" name="create_companies" value="1" @checked(old('create_companies', '1'))> Sistemde olmayan şirketleri otomatik oluştur</label>
            @endif
            @if ($tur === 'opportunities')
                <label>Satış hattı eşleşmezse kullanılacak hat
                    <select name="pipeline_id">@foreach ($pipelines as $p)<option value="{{ $p->id }}" @selected($p->is_default)>{{ $p->name }}</option>@endforeach</select>
                </label>
            @endif
            <div class="muted" style="font-size:12px;">Listede olmayan kategori, sektör, kaynak ve durum değerleri @if ($isAdmin)yönetici olduğunuz için otomatik eklenir.@else yönetici değilseniz boş bırakılır.@endif Sorumlusu eşleşmeyen kayıtlar size atanır.</div>
        </div>

        <button class="btn accent" type="submit" onclick="this.disabled=true;this.form.submit();">{{ number_format($count, 0, ',', '.') }} satırı aktar</button>
    </form>
@endsection
