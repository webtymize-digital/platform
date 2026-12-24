@extends('hrm::layout')

@section('title', 'Adaylar')

@section('hrm')
    <div class="head">
        <h1>Adaylar</h1>
        @if ($canCreate)<a href="{{ route('hrm.ise_alim.candidates.create') }}" class="btn accent">Aday ekle</a>@endif
    </div>
    @include('hrm::ise_alim.tabs')

    <div class="card">
        <form method="GET" action="{{ route('hrm.ise_alim.candidates.index') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0;">
            <label>Ara<br><input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Ad, e-posta, yetkinlik"></label>
            @if ($poolOn)<label>Etiket<br><input type="text" name="etiket" value="{{ $filters['tag'] }}" style="width: 130px;"></label>@endif
            <label>Kaynak<br><select name="kaynak"><option value="">Tümü</option>@foreach ($sources as $s)<option value="{{ $s }}" @selected($filters['source'] === $s)>{{ $s }}</option>@endforeach</select></label>
            <label>İlan<br><select name="ilan"><option value="0">Tümü</option>@foreach ($postings as $p)<option value="{{ $p->id }}" @selected($filters['posting'] === $p->id)>{{ $p->title }}</option>@endforeach</select></label>
            @if ($poolOn)<label style="display: flex; gap: 6px; align-items: center;"><input type="checkbox" name="havuz" value="1" @checked($filters['pool'])> Yalnızca havuzdakiler</label>@endif
            <button type="submit" class="btn">Filtrele</button>
        </form>
    </div>

    <div class="card" style="padding: 8px 22px;">
        @if ($candidates->isEmpty())
            <p class="muted" style="padding: 14px 0;">Aday bulunamadı.</p>
        @else
            <table>
                <thead><tr><th>Aday</th><th>İletişim</th><th>Kaynak</th><th>Durum</th>@if ($poolOn)<th>Etiketler</th>@endif</tr></thead>
                <tbody>
                    @foreach ($candidates as $c)
                        <tr>
                            <td><a href="{{ route('hrm.ise_alim.candidates.show', ['id' => $c->id]) }}"><strong>{{ $c->fullName() }}</strong></a>@if ($c->rating) <span class="muted">· {{ $c->rating }}/5</span>@endif</td>
                            <td>{{ $c->email }}<br><span class="muted" style="font-size: 12px;">{{ $c->phone }}</span></td>
                            <td>{{ $c->source }}</td>
                            <td>@if ($c->employee_id)<span class="pill active">Personel oldu</span>@elseif ($c->open_apps > 0){{ $c->open_apps }} açık başvuru @else<span class="muted">Havuzda</span>@endif</td>
                            @if ($poolOn)<td>@foreach ($c->tagList() as $t)<span class="pill role">{{ $t }}</span> @endforeach</td>@endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div style="padding: 10px 0;">{{ $candidates->links() }}</div>
        @endif
    </div>
@endsection
