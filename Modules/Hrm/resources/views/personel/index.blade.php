@extends('hrm::layout')

@section('title', 'Personel')

@section('hrm')
    <div class="head">
        <h1>Personel</h1>
        <div style="display: flex; gap: 8px;">
            @if ($canExport)
                <a href="{{ route('hrm.personel.export', request()->query()) }}" class="btn ghost">Excel/CSV indir</a>
            @endif
            @if ($canCreate)
                <a href="{{ route('hrm.personel.create') }}" class="btn accent">Yeni Personel</a>
            @endif
        </div>
    </div>

    @if ($errors->any())
        <div class="alert error">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="card">
        <form method="GET" action="{{ route('hrm.personel.index') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0;">
            <label>Ara<br><input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Ad, soyad, personel no{{ $canContact ? ', e-posta' : '' }}" style="width: 260px;"></label>
            @if ($departments->isNotEmpty())
                <label>Departman<br>
                    <select name="departman">
                        <option value="">Tümü</option>
                        @foreach ($departments as $d)
                            <option value="{{ $d->id }}" @selected($filters['department'] === $d->id)>{{ str_repeat('— ', $d->depth) }}{{ $d->name }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <label>Durum<br>
                <select name="durum">
                    <option value="active" @selected($filters['status'] === 'active')>Aktif</option>
                    <option value="left" @selected($filters['status'] === 'left')>Ayrılmış</option>
                    <option value="all" @selected($filters['status'] === 'all')>Tümü</option>
                </select>
            </label>
            <label>Sırala<br>
                <select name="sirala">
                    <option value="name" @selected($filters['sort'] === 'name')>Ada göre</option>
                    <option value="number" @selected($filters['sort'] === 'number')>Personel no</option>
                    <option value="hire" @selected($filters['sort'] === 'hire')>İşe giriş (yeni → eski)</option>
                </select>
            </label>
            <label class="hrm-check" style="padding: 0 0 8px;"><input type="checkbox" name="arsiv" value="1" @checked($filters['archived'])> <span>Yalnızca arşiv</span></label>
            <button type="submit" class="btn">Filtrele</button>
        </form>
    </div>

    <div class="card" style="padding: 8px 22px;">
        @if ($employees->isEmpty())
            <p class="muted" style="margin: 14px 0;">Kayıt bulunamadı.</p>
        @else
            <table>
                <thead><tr><th>No</th><th>Ad soyad</th><th>Departman</th><th>Pozisyon</th>@if ($canContact)<th>İletişim</th>@endif<th>Durum</th></tr></thead>
                <tbody>
                    @foreach ($employees as $e)
                        <tr>
                            <td class="muted">{{ $e->employee_number }}</td>
                            <td><a href="{{ route('hrm.personel.show', ['employee' => $e->id]) }}"><strong>{{ $e->fullName() }}</strong></a> @if ($e->id === $ownId)<span class="muted">(siz)</span>@endif<br><span class="muted" style="font-size: 13px;">{{ $e->jobTitle?->name }}</span></td>
                            <td class="muted">{{ $e->department?->name }}</td>
                            <td class="muted">{{ $e->position?->name }}</td>
                            @if ($canContact)<td class="muted" style="font-size: 13px;">{{ $e->phone }}<br>{{ $e->email }}</td>@endif
                            <td>
                                <span class="pill {{ $e->isActive() ? 'active' : 'disabled' }}">{{ $e->isActive() ? 'Aktif' : 'Ayrıldı' }}</span>
                                @if ($e->isArchived())<span class="pill role">Arşiv</span>@endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="pager">{{ $employees->links() }}</div>
        @endif
    </div>
@endsection
