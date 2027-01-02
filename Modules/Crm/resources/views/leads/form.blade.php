@extends('crm::layout')

@section('title', $lead->exists ? 'Potansiyeli Düzenle' : 'Yeni Potansiyel')

@section('crm')
    <div class="head"><h1>{{ $lead->exists ? 'Potansiyeli Düzenle' : 'Yeni Potansiyel' }}</h1><a class="btn ghost" href="{{ $lead->exists ? route('crm.leads.show', $lead->id) : route('crm.leads.index') }}">Vazgeç</a></div>
    @if ($errors->any())<div class="alert" style="background:#fbe7e5;color:var(--danger);">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <div class="card cr-form" style="max-width: 860px;">
        <form method="POST" action="{{ $lead->exists ? route('crm.leads.update', $lead->id) : route('crm.leads.store') }}">
            @csrf @if ($lead->exists) @method('PUT') @endif
            <div class="cr-grid2">
                <label>Ad<input type="text" name="first_name" value="{{ old('first_name', $lead->first_name) }}" required maxlength="100"></label>
                <label>Soyad<input type="text" name="last_name" value="{{ old('last_name', $lead->last_name) }}" maxlength="100"></label>
                <label>Şirket adı<input type="text" name="company_name" value="{{ old('company_name', $lead->company_name) }}" maxlength="200"></label>
                <label>E-posta<input type="email" name="email" value="{{ old('email', $lead->email) }}" maxlength="200"></label>
                <label>Telefon<input type="text" name="phone" value="{{ old('phone', $lead->phone) }}" maxlength="60"></label>
                <label>Kaynak<select name="source_id"><option value="">Seçilmedi</option>@foreach ($sources as $o)<option value="{{ $o->id }}" @selected((int) old('source_id', $lead->source_id) === $o->id)>{{ $o->name }}</option>@endforeach</select></label>
                @unless ($lead->isConverted())
                    <label>Durum<select name="status_id">@foreach ($statuses as $o)<option value="{{ $o->id }}" @selected((int) old('status_id', $lead->status_id) === $o->id)>{{ $o->name }}</option>@endforeach</select></label>
                @endunless
                @if ($owners->isNotEmpty())
                    <label>Sorumlu<select name="owner_membership_id">@foreach ($owners as $m)<option value="{{ $m->id }}" @selected((int) old('owner_membership_id', $lead->owner_membership_id) === $m->id)>{{ $m->user->name }}</option>@endforeach</select></label>
                @endif
            </div>
            <label>Etiketler (virgülle ayırın)<input type="text" name="labels" value="{{ old('labels', implode(', ', $lead->labels ?? [])) }}"></label>
            <label>Notlar<textarea name="notes" rows="4" maxlength="5000">{{ old('notes', $lead->notes) }}</textarea></label>
            <div class="cr-actions"><button type="submit" class="btn accent" style="min-width:110px;">Kaydet</button></div>
        </form>
    </div>
@endsection
