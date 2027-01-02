@extends('crm::layout')

@section('title', 'İçe Aktarma')

@section('crm')
    <div class="head"><h1>İçe Aktarma</h1></div>

    <div class="card" style="max-width: 760px;">
        <h2>Dosyadan kayıt aktar</h2>
        <p class="muted" style="font-size:13px;margin-top:0;">Şirketler, kişiler, potansiyeller ve fırsatlar CSV ya da Excel (.xlsx) dosyasından eklenir. Dosyanın ilk satırı sütun başlıkları olmalıdır; bir sonraki adımda sütunları alanlarla eşleştirirsiniz. En fazla {{ number_format(\Modules\Crm\Support\Importer::MAX_ROWS, 0, ',', '.') }} satır ve 5 MB.</p>
        @if ($errors->any())<div class="flash error" style="margin-bottom:12px;">{{ $errors->first() }}</div>@endif
        <form method="POST" action="{{ route('crm.import.upload') }}" enctype="multipart/form-data" style="display:grid;gap:12px;">
            @csrf
            <label>Ne aktarılacak?
                <select name="tur">@foreach ($entities as $k => $l)<option value="{{ $k }}" @selected(old('tur', $tur) === $k)>{{ $l }}</option>@endforeach</select>
            </label>
            <label>Dosya (.csv{{ $excel ? ', .xlsx' : '' }})
                <input type="file" name="dosya" accept=".csv,.txt{{ $excel ? ',.xlsx' : '' }}" required>
            </label>
            <div><button class="btn accent" type="submit">Yükle ve eşleştir</button></div>
        </form>
    </div>

    <div class="card" style="max-width: 760px;margin-top:14px;">
        <h2>Örnek şablonlar</h2>
        <p class="muted" style="font-size:13px;margin-top:0;">Sütun adlarını bilmiyorsanız şablonu indirip doldurun. Şablondaki başlıklar otomatik eşleşir.</p>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            @foreach ($entities as $k => $l)<a class="btn ghost small" href="{{ route('crm.import.template', $k) }}">{{ $l }} şablonu</a>@endforeach
        </div>
        <h3 style="margin-top:18px;">EspoCRM'den geçiş</h3>
        <p class="muted" style="font-size:13px;margin:0;">EspoCRM'de ilgili listeden <b>Dışa Aktar</b> ile CSV alın (Hesaplar → Şirketler, Kişiler, Potansiyel Müşteriler, Fırsatlar). Sütun adları (<i>First Name, Account Name, Email Address, Assigned User</i> gibi) otomatik eşleşir. Sırayla önce Şirketler, sonra Kişiler, Potansiyeller ve Fırsatlar aktarılırsa kişi ve fırsatların şirket bağlantıları da kurulur.</p>
    </div>
@endsection
