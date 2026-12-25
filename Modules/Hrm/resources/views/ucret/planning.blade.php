@extends('hrm::layout')

@section('title', 'Ücret Planlama')

@section('hrm')
    <div class="head"><h1>Ücret Planlama</h1></div>
    @include('hrm::ucret.tabs')

    <div class="card" style="padding: 8px 22px;">
        <h2>Pozisyon ücret aralıkları (aylık brüt)</h2>
        <table>
            <thead><tr><th>Pozisyon</th><th>Kişi</th><th>En az</th><th>En çok</th><th>Aralık dışı</th><th></th></tr></thead>
            <tbody>
                @forelse ($positionRows as $r)
                    <tr>
                        <td colspan="0" hidden><form id="band{{ $r['position']->id }}" method="POST" action="{{ route('hrm.ucret.planning.band', ['position' => $r['position']->id]) }}">@csrf @method('PUT')</form></td>
                            <td>{{ $r['position']->name }}</td>
                            <td>{{ $r['count'] }}</td>
                            <td>@if ($canEdit)<input type="number" step="0.01" min="0" name="min_gross" form="band{{ $r['position']->id }}" value="{{ $r['min'] }}" style="width: 120px;">@else{{ \Modules\Hrm\Support\SalaryLookup::money($r['min']) }}@endif</td>
                            <td>@if ($canEdit)<input type="number" step="0.01" min="0" name="max_gross" form="band{{ $r['position']->id }}" value="{{ $r['max'] }}" style="width: 120px;">@else{{ \Modules\Hrm\Support\SalaryLookup::money($r['max']) }}@endif</td>
                            <td>@if ($r['outside'] > 0)<span class="pill disabled">{{ $r['outside'] }} kişi</span>@else<span class="muted">—</span>@endif</td>
                            <td>@if ($canEdit)<button type="submit" class="btn small ghost" form="band{{ $r['position']->id }}">Kaydet</button>@endif</td>
                        
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">Pozisyon tanımlı değil.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card" style="padding: 8px 22px;">
        <h2>Departman bütçeleri</h2>
        <form method="GET" action="{{ route('hrm.ucret.planning') }}" style="display: flex; gap: 10px; align-items: end; margin: 8px 0;">
            <label>Yıl<br><input type="number" name="yil" value="{{ $year }}" min="2000" max="2100" style="width: 100px;"></label>
            <button type="submit" class="btn">Göster</button>
        </form>
        <table>
            <thead><tr><th>Departman</th><th>Kişi</th><th>Mevcut aylık brüt toplam</th><th>Aylık bütçe</th><th>Fark</th><th></th></tr></thead>
            <tbody>
                @forelse ($departmentRows as $r)
                    <tr>
                        <td hidden><form id="bud{{ $r['department']->id }}" method="POST" action="{{ route('hrm.ucret.planning.budget', ['department' => $r['department']->id]) }}">@csrf @method('PUT')<input type="hidden" name="year" value="{{ $year }}"></form></td>
                            <td>{{ $r['department']->name }}</td>
                            <td>{{ $r['count'] }}</td>
                            <td>{{ \Modules\Hrm\Support\SalaryLookup::money($r['total']) }}</td>
                            <td>@if ($canEdit)<input type="number" step="0.01" min="0" name="monthly_gross" form="bud{{ $r['department']->id }}" value="{{ $r['budget'] }}" style="width: 130px;">@else{{ \Modules\Hrm\Support\SalaryLookup::money($r['budget']) }}@endif</td>
                            <td>@if ($r['budget'] !== null){{ \Modules\Hrm\Support\SalaryLookup::money($r['budget'] - $r['total']) }}@else—@endif</td>
                            <td>@if ($canEdit)<button type="submit" class="btn small ghost" form="bud{{ $r['department']->id }}">Kaydet</button>@endif</td>
                        
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">Departman tanımlı değil.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
