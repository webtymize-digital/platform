@extends('hrm::layout')

@section('title', 'İzin Bakiyeleri')

@section('hrm')
    <div class="head"><h1>İzin Bakiyeleri</h1></div>
    @include('hrm::izin.tabs')

    <div class="card">
        <form method="GET" action="{{ route('hrm.izin.balances.index') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0;">
            <label>Ara<br><input type="text" name="q" value="{{ $q }}" placeholder="Ad, soyad, personel no" style="width: 220px;"></label>
            <label>Yıl<br><input type="number" name="yil" value="{{ $year }}" min="2000" max="2100" style="width: 100px;"></label>
            <button type="submit" class="btn">Göster</button>
        </form>
    </div>

    <div class="card" style="padding: 8px 22px;">
        @if ($types->isEmpty())
            <p class="muted" style="margin: 14px 0;">Bakiyesi tutulan izin türü yok. “İzin türleri” sayfasından sabit ya da kıdeme göre hakkı olan bir tür ekleyin.</p>
        @elseif ($employees->isEmpty())
            <p class="muted" style="margin: 14px 0;">Kayıt bulunamadı.</p>
        @else
            <p class="muted" style="margin: 12px 0; font-size: 13px;">Her hücre: kalan / hak. Parantez içi onay bekleyen gün. “*” elle ayarlanmış hak demek.</p>
            <table>
                <thead><tr><th>Personel</th>@foreach ($types as $t)<th>{{ $t->name }}</th>@endforeach<th></th></tr></thead>
                <tbody>
                    @foreach ($employees as $e)
                        <tr>
                            <td>{{ $e->fullName() }}<br><span class="muted" style="font-size: 12px;">{{ $e->employee_number }}</span></td>
                            @foreach ($types as $t)
                                @php $s = $summary[$e->id][$t->id] ?? null; @endphp
                                <td>
                                    @if ($s)
                                        <strong>{{ \Modules\Hrm\Support\LeaveCalculator::fmt($s['remaining']) }}</strong> / {{ \Modules\Hrm\Support\LeaveCalculator::fmt($s['entitled']) }}{{ $s['manual'] ? '*' : '' }}
                                        @if ($s['pending'] > 0)<span class="muted">({{ \Modules\Hrm\Support\LeaveCalculator::fmt($s['pending']) }})</span>@endif
                                    @endif
                                </td>
                            @endforeach
                            <td>@if ($canEdit)<a href="{{ route('hrm.izin.balances.edit', ['employee' => $e->id, 'yil' => $year]) }}" class="btn small ghost">Hakları ayarla</a>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="pager">{{ $employees->links() }}</div>
        @endif
    </div>
@endsection
