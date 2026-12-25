@extends('hrm::layout')

@section('title', 'Yeni Süreç')

@section('hrm')
    <div class="head"><h1>Yeni Süreç</h1></div>
    @include('hrm::surecler.tabs')

    <div class="card" style="max-width: 720px;">
        @if (! $onboarding && ! $offboarding)
            <p class="muted">İşe başlama ve işten ayrılma özelliklerinin ikisi de kapalı. Modül ayarlarından açabilirsiniz.</p>
        @else
            <form method="POST" action="{{ route('hrm.surecler.store') }}">
                @csrf
                <label style="display: block; margin-bottom: 12px;">Personel<br>
                    <select name="employee_id" required>
                        <option value="">Seçin</option>
                        @foreach ($employees as $e)
                            <option value="{{ $e->id }}" @selected((string) old('employee_id', $employeeId ?: '') === (string) $e->id)>{{ $e->fullName() }} ({{ $e->employee_number }}){{ $e->status === 'left' ? ' – ayrıldı' : '' }}</option>
                        @endforeach
                    </select>
                </label>
                <div style="display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 12px;">
                    <label>Süreç türü<br>
                        <select name="kind" required>
                            @if ($onboarding)<option value="onboarding" @selected(old('kind', $kind) === 'onboarding')>İşe başlama</option>@endif
                            @if ($offboarding)<option value="offboarding" @selected(old('kind', $kind) === 'offboarding')>İşten ayrılma</option>@endif
                        </select>
                    </label>
                    <label>Tarih (başlama / ayrılış)<br><input type="date" name="process_date" value="{{ old('process_date', now()->toDateString()) }}" required style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                    <label>Görev şablonu<br>
                        <select name="template_id">
                            <option value="">Şablonsuz (görevleri sonra eklerim)</option>
                            @foreach ($templates as $t)
                                <option value="{{ $t->id }}" @selected((string) old('template_id') === (string) $t->id)>{{ $t->name }} – {{ \Modules\Hrm\Models\HrmProcess::KINDS[$t->kind] }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <label style="display: block; margin-bottom: 12px;">Ayrılma nedeni (yalnızca ayrılış sürecinde)<br><input type="text" name="reason" value="{{ old('reason') }}" maxlength="255" style="width: 420px; max-width: 100%;"></label>
                <label style="display: block; margin-bottom: 14px;">İş devri yapılacak personel (isteğe bağlı)<br>
                    <select name="handover_employee_id">
                        <option value="">Seçilmedi</option>
                        @foreach ($employees->where('status', 'active') as $e)
                            <option value="{{ $e->id }}" @selected((string) old('handover_employee_id') === (string) $e->id)>{{ $e->fullName() }}</option>
                        @endforeach
                    </select>
                </label>
                <p class="muted" style="font-size: 13px;">Şablondaki görevler süreç tarihine göre vadelenerek kopyalanır. Ayrılış süreci tamamlanınca personel “ayrıldı” olur; kaydı silinmez.</p>
                <button type="submit" class="btn accent">Süreci Başlat</button>
                <a href="{{ route('hrm.surecler.index') }}" class="btn ghost">Vazgeç</a>
            </form>
        @endif
    </div>
@endsection
