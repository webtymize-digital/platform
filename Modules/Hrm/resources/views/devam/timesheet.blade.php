@extends('hrm::layout')

@section('title', 'Puantaj')

@section('hrm')
    @php($fmt = fn ($m) => \Modules\Hrm\Support\Timesheet::fmt((int) $m))
    @php($noRecords = collect($sheets)->sum(fn ($s) => $s['totals']['worked'] + $s['totals']['open_entries']) === 0)
    <div class="head"><h1>Puantaj</h1></div>
    @include('hrm::devam.tabs')

    <div class="card">
        <form method="GET" action="{{ route('hrm.devam.timesheet') }}" style="display: flex; gap: 10px; align-items: end; margin: 0;">
            <label>Ay<br><input type="month" name="ay" value="{{ $month->format('Y-m') }}" style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
            <button type="submit" class="btn">Göster</button>
            @if ($canExport)<a href="{{ route('hrm.devam.timesheet.export', ['ay' => $month->format('Y-m')]) }}" class="btn ghost">CSV indir</a>@endif
        </form>
    </div>

    @if ($noRecords && $employees->isNotEmpty())
        <div class="card"><p class="muted" style="margin: 0;">Bu ay için henüz giriş/çıkış kaydı yok, bu yüzden devamsızlık hesaplanmadı.</p></div>
    @endif

    <div class="card" style="padding: 8px 22px; overflow-x: auto;">
        <table>
            <thead><tr><th>Personel</th><th>Çalışma günü</th><th>Beklenen</th><th>Çalışılan</th><th>Geç kalma</th><th>Erken çıkma</th><th>Fazla mesai</th><th>Eksik</th><th>Devamsız</th><th>İzinli gün</th><th></th></tr></thead>
            <tbody>
                @foreach ($employees as $e)
                    @php($t = $sheets[$e->id]['totals'])
                    <tr>
                        <td>{{ $e->fullName() }}<br><span class="muted" style="font-size: 12px;">{{ $e->employee_number }}</span>@if ($t['open_entries'] > 0)<br><span style="font-size: 12px; color: var(--accent);">{{ $t['open_entries'] }} açık kayıt</span>@endif</td>
                        <td>{{ $t['workdays'] }}</td>
                        <td>{{ $fmt($t['expected']) }}</td>
                        <td>{{ $fmt($t['worked']) }}</td>
                        <td>{{ $t['late_days'] }} gün / {{ $fmt($t['late_minutes']) }}</td>
                        <td>{{ $t['early_days'] }} gün / {{ $fmt($t['early_minutes']) }}</td>
                        <td>{{ $fmt($t['overtime']) }}</td>
                        <td>{{ $fmt($t['missing']) }}</td>
                        <td>{{ $noRecords ? '—' : $t['absent_days'] }}</td>
                        <td>{{ $t['leave_days'] }}</td>
                        <td><a href="{{ route('hrm.devam.timesheet', ['ay' => $month->format('Y-m'), 'personel' => $e->id]) }}" class="btn small ghost">Günlük</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if ($detail)
        <div class="card" style="padding: 8px 22px; overflow-x: auto;">
            <h2 style="margin-top: 14px;">{{ $detail->fullName() }} – günlük döküm</h2>
            <table>
                <thead><tr><th>Gün</th><th>Düzen</th><th>Giriş</th><th>Çıkış</th><th>Çalışılan</th><th>Not</th></tr></thead>
                <tbody>
                    @foreach ($sheets[$detail->id]['days'] as $d)
                        <tr>
                            <td>{{ $d['date']->format('d.m.Y') }} {{ \Modules\Hrm\Models\HrmWorkSchedule::DAYS[$d['date']->dayOfWeekIso] }}</td>
                            <td>{{ $d['workday'] ? $d['schedule'] : '—' }}</td>
                            <td>{{ $d['first_in']?->format('H:i') ?? '' }}</td>
                            <td>{{ $d['last_out']?->format('H:i') ?? '' }}</td>
                            <td>{{ $d['worked'] > 0 ? $fmt($d['worked']) : '' }}</td>
                            <td>
                                @if ($d['holiday'])Resmi tatil @endif
                                @if ($d['leave'] > 0)İzinli @endif
                                @if ($d['absent'])<strong>Devamsız</strong> @endif
                                @if ($d['late'] > 0)Geç {{ $d['late'] }} dk @endif
                                @if ($d['early'] > 0)Erken {{ $d['early'] }} dk @endif
                                @if ($d['overtime'] > 0)Fazla mesai {{ $fmt($d['overtime']) }} @endif
                                @if ($d['open'] > 0)Çıkışı yok @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
