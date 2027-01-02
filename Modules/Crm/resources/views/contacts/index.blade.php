@extends('crm::layout')

@section('title', 'Kişiler')

@section('crm')
    <div class="head">
        <h1>Kişiler</h1>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">@include('crm::partials.io-buttons', ['entity' => 'contacts', 'canWrite' => $canWrite]) @if ($canWrite && ! $archived)<a class="btn accent" href="{{ route('crm.contacts.create') }}">Yeni Kişi</a>@endif</div>
    </div>

    <form method="GET" class="cr-toolbar">
        <input type="search" name="q" value="{{ $q }}" placeholder="Ad, e-posta, telefon ara…">
        <select name="sirket" onchange="this.form.submit()"><option value="">Tüm şirketler</option>@foreach ($companies as $o)<option value="{{ $o->id }}" @selected((string) request('sirket') === (string) $o->id)>{{ $o->name }}</option>@endforeach</select>
        <input type="text" name="sehir" value="{{ request('sehir') }}" placeholder="Şehir" style="width:120px;">
        @if ($owners->isNotEmpty())
            <select name="sorumlu" onchange="this.form.submit()"><option value="">Tüm sorumlular</option>@foreach ($owners as $m)<option value="{{ $m->id }}" @selected((string) request('sorumlu') === (string) $m->id)>{{ $m->user->name }}</option>@endforeach</select>
        @endif
        <select name="sirala" onchange="this.form.submit()"><option value="name" @selected(request('sirala', 'name') === 'name')>Ada göre</option><option value="new" @selected(request('sirala') === 'new')>En yeni</option><option value="updated" @selected(request('sirala') === 'updated')>Son güncellenen</option></select>
        <select name="arsiv" onchange="this.form.submit()"><option value="0" @selected(! $archived)>Aktif</option><option value="1" @selected($archived)>Arşiv</option></select>
        @include('crm::partials.common-filters')
        <button class="btn ghost small" type="submit">Ara</button>
    </form>

    @if ($contacts->isEmpty())
        <div class="card cr-empty">{{ $archived ? 'Arşivde kişi yok.' : 'Kayıtlı kişi bulunamadı.' }}</div>
    @else
        <div class="card" style="padding:0;overflow-x:auto;">
            <table class="cr-table">
                <thead><tr><th>Kişi</th><th>Şirket</th><th>Ünvan</th><th>E-posta</th><th>Telefon</th><th>Şehir</th><th>Sorumlu</th></tr></thead>
                <tbody>
                @foreach ($contacts as $c)
                    <tr class="cr-row" data-panel="{{ route('crm.contacts.show', [$c->id, 'panel' => 1]) }}">
                        <td><a class="cr-name" href="{{ route('crm.contacts.show', $c->id) }}">{{ $c->fullName() }}</a></td>
                        <td>{{ $c->company?->name }}</td><td>{{ $c->position }}</td><td>{{ $c->email }}</td><td>{{ $c->phone }}</td><td>{{ $c->city }}</td><td>{{ $c->owner?->user?->name }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div style="margin-top:14px;">{{ $contacts->links() }}</div>
    @endif
@endsection
