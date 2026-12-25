@extends('hrm::layout')

@section('title', 'İzin Talepleri')

@section('hrm')
    <div class="head">
        <h1>İzin ve Devamsızlık</h1>
        @if ($canCreate)
            <a href="{{ route('hrm.izin.create') }}" class="btn accent">Yeni İzin Talebi</a>
        @endif
    </div>
    @include('hrm::izin.tabs')

    <div class="card">
        <form method="GET" action="{{ route('hrm.izin.index') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0;">
            <label>Ara<br><input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Ad, soyad, personel no" style="width: 220px;"></label>
            <label>Durum<br>
                <select name="durum">
                    <option value="all" @selected($filters['status'] === 'all')>Tümü</option>
                    @foreach (\Modules\Hrm\Models\HrmLeaveRequest::STATUS_LABELS as $key => $label)
                        <option value="{{ $key }}" @selected($filters['status'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Yıl<br><input type="number" name="yil" value="{{ $filters['year'] }}" min="2000" max="2100" placeholder="Tümü" style="width: 90px;"></label>
            <button type="submit" class="btn">Filtrele</button>
            @if ($pendingCount > 0)
                <a href="{{ route('hrm.izin.index', ['durum' => 'pending']) }}" class="btn ghost">Onay bekleyenler ({{ $pendingCount }})</a>
            @endif
        </form>
    </div>

    <div class="card" style="padding: 8px 22px;">
        @if ($requests->isEmpty())
            <p class="muted" style="margin: 14px 0;">Kayıt bulunamadı.</p>
        @else
            <table>
                <thead><tr><th>Personel</th><th>İzin türü</th><th>Tarih</th><th>Gün</th><th>Durum</th><th></th></tr></thead>
                <tbody>
                    @foreach ($requests as $r)
                        <tr>
                            <td>{{ $r->employee->fullName() }}<br><span class="muted" style="font-size: 12px;">{{ $r->employee->employee_number }}</span></td>
                            <td>{{ $r->type->name }}@if ($r->reason)<br><span class="muted" style="font-size: 12px;">{{ $r->reason }}</span>@endif</td>
                            <td>{{ $r->start_date->format('d.m.Y') }}@if (! $r->end_date->equalTo($r->start_date)) – {{ $r->end_date->format('d.m.Y') }}@endif
                                @if ($r->day_part !== 'full')<br><span class="muted" style="font-size: 12px;">{{ \Modules\Hrm\Models\HrmLeaveRequest::DAY_PARTS[$r->day_part] }}@if ($r->timeRange()) {{ $r->timeRange() }}@endif</span>@endif</td>
                            <td>{{ \Modules\Hrm\Support\LeaveCalculator::fmt($r->days) }}</td>
                            <td>
                                <span class="pill {{ $r->status === 'approved' ? 'active' : ($r->status === 'pending' ? 'role' : 'disabled') }}">{{ \Modules\Hrm\Models\HrmLeaveRequest::STATUS_LABELS[$r->status] }}</span>
                                @if ($r->decision_note)<br><span class="muted" style="font-size: 12px;">{{ $r->decision_note }}</span>@endif
                                @if ($r->conflicts > 0)<br><span style="font-size: 12px; color: var(--accent);">Aynı departmanda {{ $r->conflicts }} çakışan izin/talep</span>@endif
                            </td>
                            <td style="white-space: nowrap;">
                                @if ($r->can_decide)
                                    <form method="POST" action="{{ route('hrm.izin.approve', ['id' => $r->id]) }}" class="inline">@csrf<button type="submit" class="btn small">Onayla</button></form>
                                    <form method="POST" action="{{ route('hrm.izin.reject', ['id' => $r->id]) }}" class="inline">@csrf
                                        <input type="text" name="decision_note" placeholder="Red gerekçesi" maxlength="500" required style="width: 130px;">
                                        <button type="submit" class="btn small danger">Reddet</button>
                                    </form>
                                @endif
                                @if ($r->can_cancel)
                                    <form method="POST" action="{{ route('hrm.izin.cancel', ['id' => $r->id]) }}" class="inline" onsubmit="return confirm('Bu talep iptal edilsin mi?')">@csrf<button type="submit" class="btn small ghost">İptal</button></form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="pager">{{ $requests->links() }}</div>
        @endif
    </div>
@endsection
