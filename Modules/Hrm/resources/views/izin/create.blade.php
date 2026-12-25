@extends('hrm::layout')

@section('title', 'Yeni İzin Talebi')

@section('hrm')
    <div class="head"><h1>Yeni İzin Talebi</h1></div>
    @include('hrm::izin.tabs')

    <div class="card">
        @if ($employees->isEmpty())
            <p class="muted">İzin talebi oluşturulabilecek aktif personel kaydınız yok. Hesabınızın bir personel kaydına bağlı olması gerekir.</p>
        @else
            <form method="POST" action="{{ route('hrm.izin.store') }}">
                @csrf
                <label style="display: block; margin-bottom: 12px;">Personel<br>
                    <select name="employee_id" required>
                        @if ($employees->count() > 1)<option value="">Seçin</option>@endif
                        @foreach ($employees as $e)
                            <option value="{{ $e->id }}" @selected((string) old('employee_id', $employees->count() === 1 ? $e->id : $ownId) === (string) $e->id)>{{ $e->fullName() }} ({{ $e->employee_number }})</option>
                        @endforeach
                    </select>
                </label>
                <label style="display: block; margin-bottom: 12px;">İzin türü<br>
                    <select name="leave_type_id" required>
                        <option value="">Seçin</option>
                        @foreach ($types as $t)
                            <option value="{{ $t->id }}" @selected((string) old('leave_type_id') === (string) $t->id)>{{ $t->name }}{{ $t->is_paid ? '' : ' (ücretsiz)' }}</option>
                        @endforeach
                    </select>
                </label>
                <div style="display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 12px;">
                    <label>Başlangıç<br><input type="date" name="start_date" value="{{ old('start_date') }}" required style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                    <label>Bitiş<br><input type="date" name="end_date" value="{{ old('end_date') }}" required style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                    @if ($halfDays)
                        <label>Gün kısmı<br>
                            <select name="day_part">
                                @foreach (\Modules\Hrm\Models\HrmLeaveRequest::DAY_PARTS as $key => $label)
                                    <option value="{{ $key }}" @selected(old('day_part', 'full') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Başlangıç saati<br><input type="time" name="start_time" value="{{ old('start_time') }}" style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                        <label>Bitiş saati<br><input type="time" name="end_time" value="{{ old('end_time') }}" style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                    @endif
                </div>
                <p class="muted" style="margin: 0 0 12px; font-size: 13px;">Hafta sonları ve resmi tatiller izin gününe sayılmaz. Yarım gün ve saatli izin için başlangıç ve bitiş aynı gün olmalı. Saatli izinde saatler yalnızca “Saat aralığı” seçilince kullanılır; 8 saat bir gün sayılır.</p>
                <label style="display: block; margin-bottom: 14px;">Açıklama (isteğe bağlı)<br><input type="text" name="reason" value="{{ old('reason') }}" maxlength="500" style="width: 420px; max-width: 100%;"></label>
                <button type="submit" class="btn accent">Talep Oluştur</button>
                <a href="{{ route('hrm.izin.index') }}" class="btn ghost">Vazgeç</a>
            </form>
        @endif
    </div>
@endsection
