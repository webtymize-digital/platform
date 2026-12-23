@extends('hrm::layout')

@section('title', 'Departmanı düzenle')

@section('hrm')
    <div class="head"><h1>Departmanı düzenle</h1></div>
    @include('hrm::organizasyon.tabs')

    <div class="card">
        <form method="POST" action="{{ route('hrm.organizasyon.update', ['department' => $department->id]) }}">
            @csrf @method('PUT')
            <label style="display: block; margin-bottom: 12px;">Ad<br><input type="text" name="name" value="{{ old('name', $department->name) }}" required maxlength="120" style="width: 320px;"></label>
            <label style="display: block; margin-bottom: 12px;">Üst departman<br>
                <select name="parent_id">
                    <option value="">— (en üst seviye)</option>
                    @foreach ($parents as $p)
                        <option value="{{ $p->id }}" @selected((string) old('parent_id', $department->parent_id) === (string) $p->id)>{{ str_repeat('— ', $p->depth) }}{{ $p->name }}</option>
                    @endforeach
                </select>
            </label>
            @if ($managers->isNotEmpty() || $department->manager_id)
                <label style="display: block; margin-bottom: 12px;">Departman yöneticisi<br>
                    <select name="manager_id">
                        <option value="">— (belirlenmemiş)</option>
                        @foreach ($managers as $m)
                            <option value="{{ $m->id }}" @selected((string) old('manager_id', $department->manager_id) === (string) $m->id)>{{ $m->fullName() }} ({{ $m->employee_number }})</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <label style="display: block; margin-bottom: 12px;">Açıklama<br><input type="text" name="description" value="{{ old('description', $department->description) }}" maxlength="500" style="width: 420px;"></label>
            <label class="hrm-check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $department->is_active))> <span>Aktif</span></label>
            <button type="submit" class="btn accent">Kaydet</button>
            <a href="{{ route('hrm.organizasyon.index') }}" class="btn ghost">Vazgeç</a>
        </form>
    </div>
@endsection
