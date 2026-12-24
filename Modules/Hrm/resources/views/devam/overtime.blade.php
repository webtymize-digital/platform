@extends('hrm::layout')

@section('title', 'Fazla mesai')

@section('hrm')
    <div class="head"><h1>Fazla mesai</h1></div>
    @include('hrm::devam.tabs')

    @if ($canCreate)
        <div class="card">
            <h2>Talep oluştur</h2>
            <form method="POST" action="{{ route('hrm.devam.overtime.store') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0;">
                @csrf
                <label>Personel<br>
                    <select name="employee_id" required>
                        <option value="">Seçin</option>
                        @foreach ($employees as $e)<option value="{{ $e->id }}" @selected($ownId === $e->id)>{{ $e->fullName() }}</option>@endforeach
                    </select>
                </label>
                <label>Tarih<br><input type="date" name="work_date" required style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                <label>Süre (dakika)<br><input type="number" name="minutes" min="15" max="720" required style="width: 110px;"></label>
                <label>Gerekçe<br><input type="text" name="reason" maxlength="255" style="width: 240px;"></label>
                <button type="submit" class="btn">Talep et</button>
            </form>
            <p class="muted" style="font-size: 13px; margin-bottom: 0;">Puantajda yalnızca onaylanan süre kadar fazla mesai sayılır.</p>
        </div>
    @endif

    <div class="card" style="padding: 8px 22px;">
        <form method="GET" action="{{ route('hrm.devam.overtime.index') }}" style="margin: 10px 0;">
            <select name="durum" onchange="this.form.submit()">
                <option value="all" @selected($status === 'all')>Tüm durumlar</option>
                @foreach (\Modules\Hrm\Models\HrmOvertimeRequest::STATUS_LABELS as $key => $label)<option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>@endforeach
            </select>
        </form>
        @if ($rows->isEmpty())
            <p class="muted" style="padding: 14px 0;">Talep yok.</p>
        @else
            <table>
                <thead><tr><th>Personel</th><th>Tarih</th><th>Süre</th><th>Durum</th><th></th></tr></thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr>
                            <td>{{ $r->employee->fullName() }}@if ($r->reason)<br><span class="muted" style="font-size: 12px;">{{ $r->reason }}</span>@endif</td>
                            <td>{{ $r->work_date->format('d.m.Y') }}</td>
                            <td>{{ \Modules\Hrm\Support\Timesheet::fmt($r->minutes) }}</td>
                            <td><span class="pill {{ $r->status === 'approved' ? 'active' : ($r->status === 'pending' ? 'role' : 'disabled') }}">{{ \Modules\Hrm\Models\HrmOvertimeRequest::STATUS_LABELS[$r->status] }}</span>@if ($r->decision_note)<br><span class="muted" style="font-size: 12px;">{{ $r->decision_note }}</span>@endif</td>
                            <td style="white-space: nowrap;">
                                @if ($r->can_decide)
                                    <form method="POST" action="{{ route('hrm.devam.overtime.approve', ['id' => $r->id]) }}" class="inline">@csrf<button type="submit" class="btn small">Onayla</button></form>
                                    <form method="POST" action="{{ route('hrm.devam.overtime.reject', ['id' => $r->id]) }}" class="inline" style="display: inline-flex; gap: 4px;">@csrf<input type="text" name="decision_note" placeholder="Ret gerekçesi" required maxlength="255" style="width: 130px;"><button type="submit" class="btn small danger">Reddet</button></form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div style="padding: 10px 0;">{{ $rows->links() }}</div>
        @endif
    </div>
@endsection
