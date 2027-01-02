@extends('crm::layout')

@section('title', $company->exists ? 'Şirketi Düzenle' : 'Yeni Şirket')

@section('crm')
    <div class="head"><h1>{{ $company->exists ? 'Şirketi Düzenle' : 'Yeni Şirket' }}</h1><a class="btn ghost" href="{{ $company->exists ? route('crm.companies.show', $company->id) : route('crm.companies.index') }}">Vazgeç</a></div>
    @if ($errors->any())<div class="alert" style="background:#fbe7e5;color:var(--danger);">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    @if (session('duplicate'))<div class="alert" style="background:#fff1e0;color:#b45309;">{{ session('duplicate') }}</div>@endif

    <div class="card cr-form" style="max-width: 860px;">
        <form method="POST" action="{{ $company->exists ? route('crm.companies.update', $company->id) : route('crm.companies.store') }}">
            @csrf @if ($company->exists) @method('PUT') @endif
            <label>Şirket adı<input type="text" name="name" value="{{ old('name', $company->name) }}" required maxlength="200"></label>
            <div class="cr-grid2">
                <label>Kategori<select name="category_id"><option value="">Seçilmedi</option>@foreach ($categories as $o)<option value="{{ $o->id }}" @selected((int) old('category_id', $company->category_id) === $o->id)>{{ $o->name }}</option>@endforeach</select></label>
                <label>Sektör<select name="sector_id"><option value="">Seçilmedi</option>@foreach ($sectors as $o)<option value="{{ $o->id }}" @selected((int) old('sector_id', $company->sector_id) === $o->id)>{{ $o->name }}</option>@endforeach</select></label>
                <label>Web sitesi<input type="text" name="website" value="{{ old('website', $company->website) }}" maxlength="200"></label>
                <label>Telefon<input type="text" name="phone" value="{{ old('phone', $company->phone) }}" maxlength="60"></label>
                <label>E-posta<input type="email" name="email" value="{{ old('email', $company->email) }}" maxlength="200"></label>
                <label>Ülke<input type="text" name="country" value="{{ old('country', $company->country) }}" maxlength="80"></label>
                <label>Şehir<input type="text" name="city" value="{{ old('city', $company->city) }}" maxlength="80"></label>
                @if ($owners->isNotEmpty())
                    <label>Sorumlu<select name="owner_membership_id">@foreach ($owners as $m)<option value="{{ $m->id }}" @selected((int) old('owner_membership_id', $company->owner_membership_id) === $m->id)>{{ $m->user->name }}</option>@endforeach</select></label>
                @endif
            </div>
            <label>Adres<textarea name="address" rows="2" maxlength="1000">{{ old('address', $company->address) }}</textarea></label>
            <label>Etiketler (virgülle ayırın)<input type="text" name="labels" value="{{ old('labels', implode(', ', $company->labels ?? [])) }}"></label>
            <label>Notlar<textarea name="notes" rows="4" maxlength="5000">{{ old('notes', $company->notes) }}</textarea></label>
            @if (session('duplicate'))<label><input type="checkbox" name="yine_de" value="1" style="width:auto;"> Yine de kaydet</label>@endif
            <div class="cr-actions"><button type="submit" class="btn accent" style="min-width:110px;">Kaydet</button></div>
        </form>
    </div>
@endsection
