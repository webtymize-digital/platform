@extends('crm::layout')

@section('title', 'Aktiviteler')

@section('crm')
    <div class="head"><h1>Aktiviteler</h1></div>
    <form method="GET" class="cr-toolbar">
        <input type="search" name="q" value="{{ $q }}" placeholder="Konu ara…">
        <select name="tur" onchange="this.form.submit()"><option value="">Tüm türler</option>@foreach (\Modules\Crm\Models\Activity::TYPES as $k => $l)<option value="{{ $k }}" @selected($tur === $k)>{{ $l }}</option>@endforeach</select>
        @if ($authors->isNotEmpty())
            <select name="yazan" onchange="this.form.submit()"><option value="">Tüm kullanıcılar</option>@foreach ($authors as $m)<option value="{{ $m->id }}" @selected((string) request('yazan') === (string) $m->id)>{{ $m->user->name }}</option>@endforeach</select>
        @endif
        <button class="btn ghost small" type="submit">Ara</button>
    </form>

    @if ($activities->isEmpty())
        <div class="card cr-empty">Aktivite bulunamadı. Aktiviteler bir şirket, kişi, potansiyel ya da fırsat sayfasından eklenir.</div>
    @else
        <div class="card" style="padding:0;overflow-x:auto;">
            <table class="cr-table">
                <thead><tr><th>Tarih</th><th>Tür</th><th>Konu</th><th>Kayıt</th><th>Ekleyen</th></tr></thead>
                <tbody>
                @foreach ($activities as $a)
                    @php $rel = $related[$a->related_type][$a->related_id] ?? null; @endphp
                    <tr>
                        <td style="white-space:nowrap;">{{ $a->occurred_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</td>
                        <td><span class="cr-pill">{{ $a->typeLabel() }}</span></td>
                        <td>{{ $a->subject }}</td>
                        <td>@if ($rel)<a href="{{ $rel['url'] }}">{{ \Modules\Crm\Support\Related::label($a->related_type) }}: {{ $rel['name'] }}</a>@else — @endif</td>
                        <td>{{ $a->author?->user?->name }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div style="margin-top:14px;">{{ $activities->links() }}</div>
    @endif
@endsection
