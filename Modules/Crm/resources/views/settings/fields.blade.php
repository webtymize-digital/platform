@extends('crm::layout')

@section('title', 'Alanlar')

@section('crm')
    <div class="head"><h1>Ayarlar</h1></div>
    @include('crm::settings._nav')
    <div class="cr-toolbar">
        @foreach ($entities as $k => $l)<a class="btn small {{ $entity === $k ? 'accent' : 'ghost' }}" href="{{ route('crm.fields.index', ['tur' => $k]) }}">{{ $l }}</a>@endforeach
    </div>

    <div class="card" style="max-width: 760px;">
        <h2>{{ $entities[$entity] }} formu</h2>
        <p class="muted" style="font-size:13px;margin-top:0;">Her alan için zorunlu olup olmadığını seçin ya da formdan tamamen kaldırın. Ad ve sorumlu gibi temel alanlar her zaman vardır. Kaldırılan alanın mevcut verisi silinmez.</p>
        <form method="POST" action="{{ route('crm.fields.update', $entity) }}">
            @csrf @method('PUT')
            <table class="cr-table">
                <thead><tr><th>Alan</th><th>Zorunlu</th><th>Formdan kaldır</th></tr></thead>
                <tbody>
                @foreach ($fields as $f => $label)
                    <tr>
                        <td>{{ $label }}</td>
                        <td><input type="checkbox" name="required[{{ $f }}]" value="1" @checked($rules->required($entity, $f))></td>
                        <td><input type="checkbox" name="hidden[{{ $f }}]" value="1" @checked($rules->hidden($entity, $f))></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <div class="cr-actions"><button class="btn accent" type="submit">Kaydet</button></div>
        </form>
    </div>
@endsection
