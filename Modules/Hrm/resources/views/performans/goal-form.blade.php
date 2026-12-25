@extends('hrm::layout')

@section('title', 'Hedef Ekle')

@section('hrm')
    <div class="head"><h1>Hedef Ekle</h1></div>
    @include('hrm::performans.tabs')

    <div class="card" style="max-width: 720px;">
        <form method="POST" action="{{ route('hrm.performans.goals.store') }}">
            @csrf
            <div style="display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 12px;">
                <label>Tür<br>
                    <select name="scope_type" id="gt" onchange="document.getElementById('ge').style.display=this.value==='employee'?'':'none';document.getElementById('gd').style.display=this.value==='department'?'':'none';">
                        <option value="employee">Personel hedefi</option>
                        @if ($canDepartment)<option value="department" @selected(old('scope_type') === 'department')>Departman hedefi</option>@endif
                    </select>
                </label>
                <label id="ge">Personel<br><select name="employee_id">@foreach ($employees as $e)<option value="{{ $e->id }}" @selected((int) old('employee_id', $ownId) === $e->id)>{{ $e->fullName() }}</option>@endforeach</select></label>
                @if ($canDepartment)<label id="gd" style="display: none;">Departman<br><select name="department_id">@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></label>@endif
                <label>Dönem<br><select name="cycle_id"><option value="">—</option>@foreach ($cycles as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></label>
            </div>
            <label style="display: block; margin-bottom: 12px;">Hedef<br><input type="text" name="title" value="{{ old('title') }}" required maxlength="160" style="width: 100%;"></label>
            <label style="display: block; margin-bottom: 12px;">Açıklama<br><textarea name="description" rows="3" maxlength="3000" style="width: 100%;">{{ old('description') }}</textarea></label>
            <div style="display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 14px;">
                <label>Hedef değer<br><input type="number" step="0.01" min="0.01" name="target_value" value="{{ old('target_value', 100) }}" required style="width: 130px;"></label>
                <label>Başlangıç değeri<br><input type="number" step="0.01" min="0" name="current_value" value="{{ old('current_value', 0) }}" style="width: 130px;"></label>
                <label>Birim<br><input type="text" name="unit" value="{{ old('unit') }}" maxlength="20" placeholder="%, adet, TL…" style="width: 110px;"></label>
                <label>Bitiş tarihi<br><input type="date" name="due_date" value="{{ old('due_date') }}" style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
            </div>
            <button type="submit" class="btn accent">Kaydet</button>
            <a href="{{ route('hrm.performans.goals.index') }}" class="btn ghost">Vazgeç</a>
        </form>
    </div>
@endsection
