@extends('hrm::layout')

@section('title', 'İzin haklarını ayarla')

@section('hrm')
    <div class="head"><h1>{{ $employee->fullName() }} — {{ $year }} izin hakları</h1></div>
    @include('hrm::izin.tabs')

    <div class="card">
        <p class="muted" style="margin-top: 0;">Boş bırakılan tür için hak, türün kuralından hesaplanır. Bir değer girerseniz yalnızca bu personelin bu yıl için hakkı o olur.</p>
        <form method="POST" action="{{ route('hrm.izin.balances.update', ['employee' => $employee->id, 'yil' => $year]) }}">
            @csrf @method('PUT')
            <table>
                <thead><tr><th>İzin türü</th><th>Hesaplanan hak</th><th>Kullanılan</th><th>Elle hak (gün)</th></tr></thead>
                <tbody>
                    @foreach ($types as $t)
                        @php $s = $summary[$t->id]; $default = \Modules\Hrm\Support\LeaveCalculator::defaultEntitlement($employee, $t, $year); @endphp
                        <tr>
                            <td>{{ $t->name }}</td>
                            <td>{{ \Modules\Hrm\Support\LeaveCalculator::fmt($default) }}</td>
                            <td>{{ \Modules\Hrm\Support\LeaveCalculator::fmt($s['used']) }}</td>
                            <td><input type="number" step="0.5" min="0" max="365" name="entitled[{{ $t->id }}]" value="{{ old("entitled.{$t->id}", $s['manual'] ? $s['entitled'] : '') }}" style="width: 100px;"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p style="margin-bottom: 0;"><button type="submit" class="btn accent">Kaydet</button> <a href="{{ route('hrm.izin.balances.index', ['yil' => $year]) }}" class="btn ghost">Vazgeç</a></p>
        </form>
    </div>
@endsection
