@extends('hrm::layout')

@section('title', 'Devamsızlık')

@section('hrm')
    <div class="head"><h1>Devamsızlık Kayıtları</h1></div>
    @include('hrm::izin.tabs')

    <div class="card">
        <form method="GET" action="{{ route('hrm.izin.absences.index') }}" style="display: flex; gap: 10px; align-items: end; margin: 0;">
            <label>Ay<br><input type="month" name="ay" value="{{ $month }}" style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
            <button type="submit" class="btn">Göster</button>
        </form>
    </div>

    @if ($canEdit)
        <div class="card">
            <h2>Kayıt Ekle</h2>
            <form method="POST" action="{{ route('hrm.izin.absences.store') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0;">
                @csrf
                <label>Personel<br>
                    <select name="employee_id" required>
                        <option value="">Seçin</option>
                        @foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->fullName() }} ({{ $e->employee_number }})</option>@endforeach
                    </select>
                </label>
                <label>Tarih<br><input type="date" name="date" required style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                <label>Tür<br>
                    <select name="kind">@foreach (\Modules\Hrm\Models\HrmAbsence::KINDS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>
                </label>
                <label>Not<br><input type="text" name="note" maxlength="500" style="width: 240px;"></label>
                <button type="submit" class="btn accent">Ekle</button>
            </form>
        </div>
    @endif

    <div class="card" style="padding: 8px 22px;">
        @if ($absences->isEmpty())
            <p class="muted" style="margin: 14px 0;">Bu ay için kayıt yok.</p>
        @else
            <table>
                <thead><tr><th>Tarih</th><th>Personel</th><th>Tür</th><th>Not</th><th></th></tr></thead>
                <tbody>
                    @foreach ($absences as $a)
                        <tr>
                            <td>{{ $a->date->format('d.m.Y') }}</td>
                            <td>{{ $a->employee->fullName() }}</td>
                            <td>{{ \Modules\Hrm\Models\HrmAbsence::KINDS[$a->kind] }}</td>
                            <td>{{ $a->note }}</td>
                            <td>@if ($canDelete)<form method="POST" action="{{ route('hrm.izin.absences.destroy', ['id' => $a->id]) }}" class="inline" onsubmit="return confirm('Kayıt silinsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="pager">{{ $absences->links() }}</div>
        @endif
    </div>
@endsection
