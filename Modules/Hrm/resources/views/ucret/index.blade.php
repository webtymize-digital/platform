@extends('hrm::layout')

@section('title', 'Ücretler')

@section('hrm')
    <div class="head">
        <h1>Ücret ve Yan Haklar</h1>
        @if ($canExport)<a href="{{ route('hrm.ucret.export') }}" class="btn ghost">CSV Olarak İndir</a>@endif
    </div>
    @include('hrm::ucret.tabs')

    <div class="card">
        <form method="GET" action="{{ route('hrm.ucret.index') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0;">
            <label>Ara<br><input type="text" name="q" value="{{ $q }}" placeholder="Ad, soyad, personel no" style="width: 220px;"></label>
            <label>Durum<br>
                <select name="durum">
                    <option value="active" @selected($status === 'active')>Çalışanlar</option>
                    <option value="left" @selected($status === 'left')>Ayrılanlar</option>
                    <option value="all" @selected($status === 'all')>Tümü</option>
                </select>
            </label>
            <button type="submit" class="btn">Filtrele</button>
            @if ($pendingCount > 0)<a href="{{ route('hrm.ucret.approvals') }}" class="btn ghost">Onay bekleyenler ({{ $pendingCount }})</a>@endif
        </form>
    </div>

    <div class="card" style="padding: 8px 22px;">
        @if ($employees->isEmpty())
            <p class="muted" style="margin: 14px 0;">Kayıt bulunamadı.</p>
        @else
            <table>
                <thead><tr><th>Personel</th><th>Departman</th><th>Brüt</th><th>Net</th><th>Yürürlük</th><th></th></tr></thead>
                <tbody>
                    @foreach ($employees as $e)
                        @php $s = $current->get($e->id); @endphp
                        <tr>
                            <td>{{ $e->fullName() }}<br><span class="muted" style="font-size: 12px;">{{ $e->employee_number }}</span></td>
                            <td>{{ $e->department?->name ?? '—' }}</td>
                            <td>{{ $s ? \Modules\Hrm\Support\SalaryLookup::money($s->grossValue(), $s->currency) : '—' }}@if ($s)<br><span class="muted" style="font-size: 12px;">{{ \Modules\Hrm\Models\HrmSalary::PERIODS[$s->period] }}</span>@endif</td>
                            <td>{{ $s ? \Modules\Hrm\Support\SalaryLookup::money($s->netValue(), $s->currency) : '—' }}</td>
                            <td>{{ $s?->effective_date->format('d.m.Y') ?? '—' }}</td>
                            <td><a href="{{ route('hrm.ucret.show', ['employee' => $e->id]) }}" class="btn small ghost">Aç</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $employees->links() }}
        @endif
    </div>
@endsection
