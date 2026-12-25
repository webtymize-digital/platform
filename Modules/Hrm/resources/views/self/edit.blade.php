@extends('hrm::layout')

@section('title', 'Bilgilerimi Güncelle')

@section('hrm')
    <div class="head"><h1>Bilgilerimi Güncelle</h1></div>
    @if ($errors->any())<div class="alert error">@foreach ($errors->all() as $err)<div>{{ $err }}</div>@endforeach</div>@endif

    <div class="card">
        <p class="muted">Yalnızca iletişim bilgilerinizi değiştirebilirsiniz. Diğer bilgiler için İK birimiyle görüşün.</p>
        <form method="POST" action="{{ route('hrm.self_servis.update') }}" enctype="multipart/form-data">
            @csrf @method('PUT')
            <label>Telefon<br><input type="text" name="phone" value="{{ old('phone', $e->phone) }}" maxlength="30"></label>
            <label>Adres<br><input type="text" name="address" value="{{ old('address', $e->address) }}" maxlength="500" style="width: 100%;"></label>
            <label>Acil durum kişisi<br><input type="text" name="emergency_name" value="{{ old('emergency_name', $e->emergency_name) }}" maxlength="120"></label>
            <label>Acil durum telefonu<br><input type="text" name="emergency_phone" value="{{ old('emergency_phone', $e->emergency_phone) }}" maxlength="30"></label>
            @if ($photoOn)
                <label>Profil fotoğrafı (jpg, png, webp; en çok 2 MB)<br><input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
                @if ($e->photo_file_id)<label style="display: flex; gap: 6px; align-items: center;"><input type="checkbox" name="remove_photo" value="1"> Mevcut fotoğrafı kaldır</label>@endif
            @endif
            <button type="submit" class="btn accent">Kaydet</button>
            <a href="{{ route('hrm.self_servis.index') }}" class="btn ghost">Vazgeç</a>
        </form>
    </div>
@endsection
