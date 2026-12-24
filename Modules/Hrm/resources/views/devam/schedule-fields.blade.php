@php
    $days = old('work_days', $s?->work_days ?? [1, 2, 3, 4, 5]);
@endphp
<div style="display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 10px; align-items: end;">
    <label>Ad<br><input type="text" name="name" value="{{ old('name', $s?->name) }}" required maxlength="100" style="width: 240px;"></label>
    <label>Başlangıç<br><input type="time" name="start_time" value="{{ old('start_time', $s?->start_time ?? '09:00') }}" required style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
    <label>Bitiş<br><input type="time" name="end_time" value="{{ old('end_time', $s?->end_time ?? '18:00') }}" required style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
    <label>Mola (dk)<br><input type="number" name="break_minutes" value="{{ old('break_minutes', $s?->break_minutes ?? 60) }}" min="0" max="480" style="width: 90px;"></label>
    <label style="display: flex; gap: 6px; align-items: center;"><input type="checkbox" name="break_paid" value="1" @checked(old('break_paid', $s?->break_paid ?? false))> Mola ücretli</label>
    <label>Tolerans (dk)<br><input type="number" name="grace_minutes" value="{{ old('grace_minutes', $s?->grace_minutes ?? 10) }}" min="0" max="120" style="width: 90px;"></label>
</div>
<div style="display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 12px;">
    @foreach (\Modules\Hrm\Models\HrmWorkSchedule::DAYS as $n => $label)
        <label style="display: flex; gap: 4px; align-items: center;"><input type="checkbox" name="work_days[]" value="{{ $n }}" @checked(in_array($n, array_map('intval', (array) $days), true))> {{ $label }}</label>
    @endforeach
</div>
