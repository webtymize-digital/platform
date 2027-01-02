@extends('crm::layout')

@section('title', 'Potansiyeller')

@section('crm')
    <div class="head">
        <h1>Potansiyeller</h1>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">@include('crm::partials.io-buttons', ['entity' => 'leads', 'canWrite' => $canWrite]) @if ($canWrite && ! $archived)<a class="btn accent" href="{{ route('crm.leads.create') }}">Yeni Potansiyel</a>@endif</div>
    </div>

    <form method="GET" class="cr-toolbar">
        <input type="search" name="q" value="{{ $q }}" placeholder="Ad, şirket, e-posta, telefon ara…">
        <select name="durum" onchange="this.form.submit()">
            <option value="">Çevrilmemişler</option>
            @foreach ($statuses as $o)@unless ($o->flag === 'converted')<option value="{{ $o->id }}" @selected($durum === (string) $o->id)>{{ $o->name }}</option>@endunless @endforeach
            <option value="cevrilen" @selected($durum === 'cevrilen')>Çevrilenler</option>
        </select>
        <select name="kaynak" onchange="this.form.submit()"><option value="">Tüm kaynaklar</option>@foreach ($sources as $o)<option value="{{ $o->id }}" @selected((string) request('kaynak') === (string) $o->id)>{{ $o->name }}</option>@endforeach</select>
        @if ($owners->isNotEmpty())
            <select name="sorumlu" onchange="this.form.submit()"><option value="">Tüm sorumlular</option>@foreach ($owners as $m)<option value="{{ $m->id }}" @selected((string) request('sorumlu') === (string) $m->id)>{{ $m->user->name }}</option>@endforeach</select>
        @endif
        <select name="arsiv" onchange="this.form.submit()"><option value="0" @selected(! $archived)>Aktif</option><option value="1" @selected($archived)>Arşiv</option></select>
        @include('crm::partials.common-filters')
        <button class="btn ghost small" type="submit">Ara</button>
    </form>

    @if ($leads->isEmpty())
        <div class="card cr-empty">{{ $archived ? 'Arşivde potansiyel yok.' : 'Potansiyel bulunamadı.' }}</div>
    @else
        <div class="card" style="padding:0;overflow-x:auto;">
            <table class="cr-table">
                <thead><tr><th>Potansiyel</th><th>Şirket</th><th>E-posta</th><th>Telefon</th><th>Kaynak</th><th>Durum</th><th>Sorumlu</th></tr></thead>
                <tbody>
                @foreach ($leads as $l)
                    <tr class="cr-row" data-panel="{{ route('crm.leads.show', [$l->id, 'panel' => 1]) }}">
                        <td><a class="cr-name" href="{{ route('crm.leads.show', $l->id) }}">{{ $l->fullName() }}</a></td>
                        <td>{{ $l->company_name }}</td><td>{{ $l->email }}</td><td>{{ $l->phone }}</td><td>{{ $l->source?->name }}</td>
                        <td><span class="cr-pill">{{ $l->isConverted() ? 'Çevrildi' : ($l->status?->name ?? '—') }}</span></td>
                        <td>{{ $l->owner?->user?->name }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div style="margin-top:14px;">{{ $leads->links() }}</div>
    @endif
@endsection
