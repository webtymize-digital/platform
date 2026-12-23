@extends('hrm::layout')

@section('title', 'Belgeler')

@section('hrm')
    <div class="head">
        <h1>Belge Yönetimi</h1>
        @if ($canCreate)
            <a href="{{ route('hrm.belge.create', ['personel' => $filters['employee'] ?: null]) }}" class="btn accent">Belge yükle</a>
        @endif
    </div>
    @include('hrm::belge.tabs')

    @if ($validityOn && $counts && ($counts['expired'] > 0 || $counts['expiring'] > 0))
        <div class="card">
            @if ($counts['expired'] > 0)
                <a href="{{ route('hrm.belge.index', ['durum' => 'expired']) }}" class="btn small danger">Süresi dolmuş: {{ $counts['expired'] }}</a>
            @endif
            @if ($counts['expiring'] > 0)
                <a href="{{ route('hrm.belge.index', ['durum' => 'expiring']) }}" class="btn small ghost">30 gün içinde dolacak: {{ $counts['expiring'] }}</a>
            @endif
        </div>
    @endif

    <div class="card">
        <form method="GET" action="{{ route('hrm.belge.index') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0;">
            <label>Ara<br><input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Başlık, personel adı" style="width: 220px;"></label>
            <label>Kategori<br>
                <select name="kategori">
                    <option value="0">Tümü</option>
                    @foreach ($categories as $c)
                        <option value="{{ $c->id }}" @selected($filters['category'] === $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
            </label>
            @if ($validityOn)
                <label>Süre<br>
                    <select name="durum">
                        <option value="all" @selected($filters['validity'] === 'all')>Tümü</option>
                        <option value="expiring" @selected($filters['validity'] === 'expiring')>Yakında dolacak</option>
                        <option value="expired" @selected($filters['validity'] === 'expired')>Süresi dolmuş</option>
                    </select>
                </label>
            @endif
            @if ($filters['employee'])<input type="hidden" name="personel" value="{{ $filters['employee'] }}">@endif
            <label style="display: flex; gap: 6px; align-items: center;"><input type="checkbox" name="gecmis" value="1" @checked($filters['history'])> Eski sürümler de</label>
            <button type="submit" class="btn">Filtrele</button>
        </form>
    </div>

    <div class="card" style="padding: 8px 22px;">
        @if ($documents->isEmpty())
            <p class="muted" style="margin: 14px 0;">Kayıt bulunamadı.</p>
        @else
            <table>
                <thead><tr><th>Belge</th><th>Personel</th><th>Kategori</th>@if ($validityOn)<th>Geçerlilik</th>@endif<th></th></tr></thead>
                <tbody>
                    @foreach ($documents as $d)
                        <tr>
                            <td><a href="{{ route('hrm.belge.show', ['id' => $d->id]) }}">{{ $d->title }}</a>@if (! $d->is_current)<br><span class="muted" style="font-size: 12px;">Eski sürüm</span>@endif</td>
                            <td>{{ $d->employee->fullName() }}</td>
                            <td>{{ $d->category->name }}@if ($d->category->is_sensitive) <span class="pill disabled">Hassas</span>@endif</td>
                            @if ($validityOn)
                                @php $v = $d->validity(); @endphp
                                <td>
                                    @if ($d->expires_at){{ $d->expires_at->format('d.m.Y') }}@else<span class="muted">—</span>@endif
                                    @if ($d->is_current && $v === 'expired')<br><span class="pill disabled">Süresi doldu</span>@elseif ($d->is_current && $v === 'expiring')<br><span class="pill role">Yakında doluyor</span>@endif
                                    @if ($d->is_current && $d->renew_at && $d->renew_at->lte(today()) && $v !== 'expired')<br><span class="pill role">Yenileme zamanı</span>@endif
                                </td>
                            @endif
                            <td style="white-space: nowrap;"><a href="{{ route('hrm.belge.download', ['id' => $d->id]) }}" class="btn small ghost">İndir</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $documents->links() }}
        @endif
    </div>
@endsection
