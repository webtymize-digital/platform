@extends('crm::layout')

@section('title', $contact->exists ? 'Kişiyi Düzenle' : 'Yeni Kişi')

@section('crm')
    <div class="head"><h1>{{ $contact->exists ? 'Kişiyi Düzenle' : 'Yeni Kişi' }}</h1><a class="btn ghost" href="{{ $contact->exists ? route('crm.contacts.show', $contact->id) : route('crm.contacts.index') }}">Vazgeç</a></div>
    @if ($errors->any())<div class="alert" style="background:#fbe7e5;color:var(--danger);">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    @if (session('duplicate'))<div class="alert" style="background:#fff1e0;color:#b45309;">{{ session('duplicate') }}</div>@endif

    <div class="card cr-form" style="max-width: 860px;">
        <form method="POST" action="{{ $contact->exists ? route('crm.contacts.update', $contact->id) : route('crm.contacts.store') }}">
            @csrf @if ($contact->exists) @method('PUT') @endif
            <div class="cr-grid2">
                <label>Ad<input type="text" name="first_name" value="{{ old('first_name', $contact->first_name) }}" required maxlength="100"></label>
                <label>Soyad<input type="text" name="last_name" value="{{ old('last_name', $contact->last_name) }}" maxlength="100"></label>
                <label>Şirket (isteğe bağlı)<select name="company_id"><option value="">Bağımsız kişi</option>@foreach ($companies as $o)<option value="{{ $o->id }}" @selected((int) old('company_id', $contact->company_id) === $o->id)>{{ $o->name }}</option>@endforeach</select></label>
                <label>Ünvan<input type="text" name="position" value="{{ old('position', $contact->position) }}" maxlength="120"></label>
                <label>E-posta<input type="email" name="email" value="{{ old('email', $contact->email) }}" maxlength="200"></label>
                <label>Telefon<input type="text" name="phone" value="{{ old('phone', $contact->phone) }}" maxlength="60"></label>
                <label>Alternatif iletişim<input type="text" name="alt_contact" value="{{ old('alt_contact', $contact->alt_contact) }}" maxlength="200"></label>
                <label>Ülke<input type="text" name="country" value="{{ old('country', $contact->country) }}" maxlength="80"></label>
                <label>Şehir<input type="text" name="city" value="{{ old('city', $contact->city) }}" maxlength="80"></label>
                @if ($owners->isNotEmpty())
                    <label>Sorumlu<select name="owner_membership_id">@foreach ($owners as $m)<option value="{{ $m->id }}" @selected((int) old('owner_membership_id', $contact->owner_membership_id) === $m->id)>{{ $m->user->name }}</option>@endforeach</select></label>
                @endif
            </div>
            <label>Adres<textarea name="address" rows="2" maxlength="1000">{{ old('address', $contact->address) }}</textarea></label>
            <label>Etiketler (virgülle ayırın)<input type="text" name="labels" value="{{ old('labels', implode(', ', $contact->labels ?? [])) }}"></label>
            <label>Notlar<textarea name="notes" rows="4" maxlength="5000">{{ old('notes', $contact->notes) }}</textarea></label>
            @if (session('duplicate'))<label><input type="checkbox" name="yine_de" value="1" style="width:auto;"> Yine de kaydet</label>@endif
            <div class="cr-actions"><button type="submit" class="btn accent" style="min-width:110px;">Kaydet</button></div>
        </form>
    </div>
@endsection
