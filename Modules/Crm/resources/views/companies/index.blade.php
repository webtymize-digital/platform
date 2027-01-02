@extends('crm::layout')

@section('title', 'Şirketler')

@section('crm')
    <div class="head">
        <h1>Şirketler</h1>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">@include('crm::partials.io-buttons', ['entity' => 'companies', 'canWrite' => $canWrite]) @if ($canWrite && ! $archived)<a class="btn accent" href="{{ route('crm.companies.create') }}">Yeni Şirket</a>@endif</div>
    </div>

    <form method="GET" class="cr-toolbar">
        <input type="search" name="q" value="{{ $q }}" placeholder="Şirket, e-posta, telefon ara…">
        <select name="kategori" onchange="this.form.submit()"><option value="">Tüm kategoriler</option>@foreach ($categories as $o)<option value="{{ $o->id }}" @selected((string) request('kategori') === (string) $o->id)>{{ $o->name }}</option>@endforeach</select>
        <select name="sektor" onchange="this.form.submit()"><option value="">Tüm sektörler</option>@foreach ($sectors as $o)<option value="{{ $o->id }}" @selected((string) request('sektor') === (string) $o->id)>{{ $o->name }}</option>@endforeach</select>
        <input type="text" name="sehir" value="{{ request('sehir') }}" placeholder="Şehir" style="width:120px;">
        @if ($owners->isNotEmpty())
            <select name="sorumlu" onchange="this.form.submit()"><option value="">Tüm sorumlular</option>@foreach ($owners as $m)<option value="{{ $m->id }}" @selected((string) request('sorumlu') === (string) $m->id)>{{ $m->user->name }}</option>@endforeach</select>
        @endif
        <select name="sirala" onchange="this.form.submit()">@foreach ($sorts as $k => $l)<option value="{{ $k }}" @selected(request('sirala', 'name') === $k)>{{ $l }}</option>@endforeach</select>
        <select name="arsiv" onchange="this.form.submit()"><option value="0" @selected(! $archived)>Aktif</option><option value="1" @selected($archived)>Arşiv</option></select>
        @include('crm::partials.common-filters')
        <button class="btn ghost small" type="submit">Ara</button>
    </form>

    @if ($companies->isEmpty())
        <div class="card cr-empty">{{ $archived ? 'Arşivde şirket yok.' : 'Kayıtlı şirket bulunamadı.' }}</div>
    @else
        <div class="card" style="padding:0;overflow-x:auto;">
            <table class="cr-table">
                <thead><tr><th>Şirket</th><th>Kategori</th><th>Sektör</th><th>Şehir</th><th>Telefon</th><th>Kişi</th><th>Sorumlu</th></tr></thead>
                <tbody>
                @foreach ($companies as $c)
                    <tr class="cr-row" data-panel="{{ route('crm.companies.show', [$c->id, 'panel' => 1]) }}">
                        <td><a class="cr-name" href="{{ route('crm.companies.show', $c->id) }}">{{ $c->name }}</a></td>
                        <td>{{ $c->category?->name }}</td><td>{{ $c->sector?->name }}</td><td>{{ $c->city }}</td><td>{{ $c->phone }}</td>
                        <td>{{ $c->contacts_count }}</td><td>{{ $c->owner?->user?->name }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div style="margin-top:14px;">{{ $companies->links() }}</div>
    @endif
@endsection
