@extends('crm::layout')

@section('title', $opp->exists ? 'Fırsatı Düzenle' : 'Yeni Fırsat')

@section('crm')
    <div class="head"><h1>{{ $opp->exists ? 'Fırsatı Düzenle' : 'Yeni Fırsat' }}</h1><a class="btn ghost" href="{{ $opp->exists ? route('crm.opportunities.show', $opp->id) : route('crm.opportunities.index') }}">Vazgeç</a></div>
    @if ($errors->any())<div class="alert" style="background:#fbe7e5;color:var(--danger);">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <div class="card cr-form" style="max-width: 860px;">
        <form method="POST" action="{{ $opp->exists ? route('crm.opportunities.update', $opp->id) : route('crm.opportunities.store') }}">
            @csrf @if ($opp->exists) @method('PUT') @endif
            <label>Fırsat adı<input type="text" name="name" value="{{ old('name', $opp->name) }}" required maxlength="200"></label>
            <div class="cr-grid2">
                <label>Satış hattı<select name="pipeline_id" id="opPipe">@foreach ($pipelines as $p)<option value="{{ $p->id }}" @selected((int) old('pipeline_id', $opp->pipeline_id) === $p->id)>{{ $p->name }}</option>@endforeach</select></label>
                <label>Aşama<select name="stage_id" id="opStage">@foreach ($pipelines as $p)@foreach ($p->stages as $s)<option value="{{ $s->id }}" data-pipe="{{ $p->id }}" @selected((int) old('stage_id', $opp->stage_id) === $s->id)>{{ $s->name }}</option>@endforeach @endforeach</select></label>
                <label>Tutar<input type="text" name="amount" value="{{ old('amount', $opp->amount) }}" inputmode="decimal"></label>
                <label>Para birimi<select name="currency">@foreach ($currencies as $k => $sym)<option value="{{ $k }}" @selected(old('currency', $opp->currency) === $k)>{{ $k }} {{ $sym }}</option>@endforeach</select></label>
                <label>Beklenen kapanış<input type="text" name="expected_close_date" value="{{ old('expected_close_date', $opp->expected_close_date?->format('Y-m-d')) }}" placeholder="YYYY-AA-GG"></label>
                @if ($owners->isNotEmpty())
                    <label>Sorumlu<select name="owner_membership_id">@foreach ($owners as $m)<option value="{{ $m->id }}" @selected((int) old('owner_membership_id', $opp->owner_membership_id) === $m->id)>{{ $m->user->name }}</option>@endforeach</select></label>
                @endif
                <label>Şirket<select name="company_id"><option value="">Seçilmedi</option>@foreach ($companies as $c)<option value="{{ $c->id }}" @selected((int) old('company_id', $opp->company_id) === $c->id)>{{ $c->name }}</option>@endforeach</select></label>
                <label>Kişi<select name="contact_id"><option value="">Seçilmedi</option>@foreach ($contacts as $c)<option value="{{ $c->id }}" @selected((int) old('contact_id', $opp->contact_id) === $c->id)>{{ $c->fullName() }}</option>@endforeach</select></label>
            </div>
            <label>Notlar<textarea name="notes" rows="4" maxlength="5000">{{ old('notes', $opp->notes) }}</textarea></label>
            <div class="cr-actions"><button type="submit" class="btn accent" style="min-width:110px;">Kaydet</button></div>
        </form>
    </div>
    <script>
        (function () {
            var pipe = document.getElementById('opPipe'), stage = document.getElementById('opStage');
            function sync() {
                var first = null;
                Array.prototype.forEach.call(stage.options, function (o) { var ok = o.dataset.pipe === pipe.value; o.hidden = !ok; o.disabled = !ok; if (ok && !first) first = o; });
                if (stage.selectedOptions[0] && stage.selectedOptions[0].disabled && first) stage.value = first.value;
            }
            pipe.addEventListener('change', sync); sync();
        })();
    </script>
@endsection
