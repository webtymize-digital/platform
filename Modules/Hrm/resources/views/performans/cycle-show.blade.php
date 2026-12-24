@extends('hrm::layout')

@section('title', $cycle->name)

@section('hrm')
    <div class="head"><h1>{{ $cycle->name }}</h1></div>
    @include('hrm::performans.tabs')

    @if ($threeSixty && $cycle->status === 'open')
        <div class="card">
            <h2>360 derece değerlendirme ata</h2>
            <form method="POST" action="{{ route('hrm.performans.cycles.assign', ['id' => $cycle->id]) }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0;">
                @csrf
                <label>Değerlendirilen<br><select name="employee_id" required>@foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->fullName() }}</option>@endforeach</select></label>
                <label>Değerlendiren<br><select name="reviewer_id" required>@foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->fullName() }}</option>@endforeach</select></label>
                <label>Tür<br><select name="type"><option value="peer">Ekip arkadaşı</option><option value="subordinate">Ast</option></select></label>
                <button type="submit" class="btn">Ata</button>
            </form>
        </div>
    @endif

    <div class="card" style="padding: 8px 22px;">
        <table>
            <thead><tr><th>Değerlendirilen</th><th>Değerlendiren</th><th>Tür</th><th>Durum</th><th>Puan</th></tr></thead>
            <tbody>
                @foreach ($reviews as $r)
                    <tr>
                        <td><a href="{{ route('hrm.performans.result', ['cycleId' => $cycle->id, 'employeeId' => $r->employee_id]) }}">{{ $r->employee->fullName() }}</a></td>
                        <td>{{ $r->reviewer->fullName() }}</td>
                        <td>{{ \Modules\Hrm\Models\HrmReview::TYPES[$r->type] }}</td>
                        <td>{{ $r->status === 'submitted' ? 'Gönderildi' : 'Bekliyor' }}</td>
                        <td>{{ $r->score }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
