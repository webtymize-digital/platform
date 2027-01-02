@extends('crm::layout')

@section('title', $lead->exists ? 'Potansiyeli Düzenle' : 'Yeni Potansiyel')

@section('crm')
    <div class="head"><h1>{{ $lead->exists ? 'Potansiyeli Düzenle' : 'Yeni Potansiyel' }}</h1><a class="btn ghost" href="{{ $lead->exists ? route('crm.leads.show', $lead->id) : route('crm.leads.index') }}">Vazgeç</a></div>
    @if ($errors->any())<div class="alert" style="background:#fbe7e5;color:var(--danger);">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <div class="card cr-form" style="max-width: 860px;">
        <form method="POST" action="{{ $lead->exists ? route('crm.leads.update', $lead->id) : route('crm.leads.store') }}">
            @csrf @if ($lead->exists) @method('PUT') @endif
            @php $fr = app(\Modules\Crm\Support\FieldRules::class); $rq = fn ($f) => $fr->required('lead', $f) ? ' *' : ''; @endphp
            <div class="cr-grid2">
                <label>Ad<input type="text" name="first_name" value="{{ old('first_name', $lead->first_name) }}" required maxlength="100"></label>
                @if ($fr->show('lead', 'last_name'))<label>Soyad{{ $rq('last_name') }}<input type="text" name="last_name" value="{{ old('last_name', $lead->last_name) }}" maxlength="100"></label>@endif
                @if ($fr->show('lead', 'company_name'))<label>Şirket adı{{ $rq('company_name') }}<input type="text" name="company_name" value="{{ old('company_name', $lead->company_name) }}" maxlength="200"></label>@endif
                @if ($fr->show('lead', 'email'))<label>E-posta{{ $rq('email') }}<input type="email" name="email" value="{{ old('email', $lead->email) }}" maxlength="200"></label>@endif
                @if ($fr->show('lead', 'phone'))<label>Telefon{{ $rq('phone') }}<input type="text" name="phone" value="{{ old('phone', $lead->phone) }}" maxlength="60"></label>@endif
                @if ($fr->show('lead', 'source_id'))<label>Kaynak{{ $rq('source_id') }}<select name="source_id"><option value="">Seçilmedi</option>@foreach ($sources as $o)<option value="{{ $o->id }}" @selected((int) old('source_id', $lead->source_id) === $o->id)>{{ $o->name }}</option>@endforeach</select></label>@endif
                @if ($fr->show('lead', 'interest'))<label>İlgilenilen ürün/hizmet{{ $rq('interest') }}<input type="text" name="interest" value="{{ old('interest', $lead->interest) }}" maxlength="200"></label>@endif
                @if ($fr->show('lead', 'last_contact_on'))<label>Son iletişim tarihi{{ $rq('last_contact_on') }}<input type="date" name="last_contact_on" value="{{ old('last_contact_on', $lead->last_contact_on?->format('Y-m-d')) }}"></label>@endif
                @if ($fr->show('lead', 'next_follow_up_on'))<label>Sonraki takip tarihi{{ $rq('next_follow_up_on') }}<input type="date" name="next_follow_up_on" value="{{ old('next_follow_up_on', $lead->next_follow_up_on?->format('Y-m-d')) }}"></label>@endif
                @unless ($lead->isConverted())
                    <label>Durum<select name="status_id">@foreach ($statuses as $o)<option value="{{ $o->id }}" @selected((int) old('status_id', $lead->status_id) === $o->id)>{{ $o->name }}</option>@endforeach</select></label>
                @endunless
                @if ($owners->isNotEmpty())
                    <label>Sorumlu<select name="owner_membership_id">@foreach ($owners as $m)<option value="{{ $m->id }}" @selected((int) old('owner_membership_id', $lead->owner_membership_id) === $m->id)>{{ $m->user->name }}</option>@endforeach</select></label>
                @endif
            </div>
            <label>Etiketler (virgülle ayırın)<input type="text" name="labels" value="{{ old('labels', implode(', ', $lead->labels ?? [])) }}"></label>
            @if ($fr->show('lead', 'notes'))<label>Notlar{{ $rq('notes') }}<textarea name="notes" rows="4" maxlength="5000">{{ old('notes', $lead->notes) }}</textarea></label>@endif
            <div class="cr-actions"><button type="submit" class="btn accent" style="min-width:110px;">Kaydet</button></div>
        </form>
    </div>
@endsection
