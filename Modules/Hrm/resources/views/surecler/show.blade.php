@extends('hrm::layout')

@section('title', 'Süreç')

@section('hrm')
    @php($isOff = $process->kind === 'offboarding')
    <div class="head">
        <h1>{{ $process->employee->fullName() }} – {{ \Modules\Hrm\Models\HrmProcess::KINDS[$process->kind] }}</h1>
        <a href="{{ route('hrm.surecler.index') }}" class="btn ghost">Listeye dön</a>
    </div>
    @include('hrm::surecler.tabs')

    <div class="card">
        <p style="margin: 0 0 6px;">
            <span class="pill {{ $process->status === 'done' ? 'active' : ($process->status === 'open' ? 'role' : 'disabled') }}">{{ \Modules\Hrm\Models\HrmProcess::STATUS_LABELS[$process->status] }}</span>
            &nbsp; {{ $isOff ? 'Ayrılış' : 'Başlangıç' }} tarihi: <strong>{{ $process->process_date->format('d.m.Y') }}</strong>
            @if ($process->completed_at) &nbsp; Tamamlandı: {{ $process->completed_at->format('d.m.Y') }}@endif
        </p>
        <div style="background: #eee; border-radius: 8px; height: 10px; max-width: 420px; overflow: hidden;"><div style="background: var(--accent, #0a7); height: 10px; width: {{ $progress }}%;"></div></div>
        <p class="muted" style="margin: 6px 0 0; font-size: 13px;">İlerleme %{{ $progress }} ({{ $process->tasks->where('is_done', true)->count() }}/{{ $process->tasks->count() }} görev)</p>
    </div>

    <div class="card" style="padding: 8px 22px;">
        <h2 style="margin-top: 14px;">Görevler</h2>
        @if ($process->tasks->isEmpty())
            <p class="muted">Görev yok.</p>
        @else
            <table>
                <thead><tr><th style="width: 40px;"></th><th>Görev</th><th>Sorumlu</th><th>Vade</th><th></th></tr></thead>
                <tbody>
                    @foreach ($process->tasks as $t)
                        <tr>
                            <td>
                                @if ($canUpdate)
                                    <form method="POST" action="{{ route('hrm.surecler.tasks.toggle', ['id' => $process->id, 'task' => $t->id]) }}" class="inline">@csrf @method('PUT')<button type="submit" class="btn small {{ $t->is_done ? 'accent' : 'ghost' }}" title="{{ $t->is_done ? 'Yeniden aç' : 'Tamamlandı işaretle' }}">{{ $t->is_done ? '✓' : '○' }}</button></form>
                                @else
                                    {{ $t->is_done ? '✓' : '○' }}
                                @endif
                            </td>
                            <td>{{ $t->title }}</td>
                            <td>{{ $t->assignee?->fullName() ?? $t->responsible ?? '—' }}</td>
                            <td>
                                {{ $t->due_date?->format('d.m.Y') ?? '—' }}
                                @if ($t->isOverdue() && $process->isOpen())<span style="color: var(--accent); font-size: 12px;"> gecikti</span>@endif
                            </td>
                            <td>
                                @if ($canUpdate)
                                    <form method="POST" action="{{ route('hrm.surecler.tasks.destroy', ['id' => $process->id, 'task' => $t->id]) }}" class="inline" onsubmit="return confirm('Görev silinsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if ($canUpdate)
            <form method="POST" action="{{ route('hrm.surecler.tasks.store', ['id' => $process->id]) }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 14px 0;">
                @csrf
                <label>Yeni görev<br><input type="text" name="title" required maxlength="160" style="width: 260px;"></label>
                <label>Sorumlu birim<br><input type="text" name="responsible" maxlength="60" placeholder="Bilgi İşlem" style="width: 160px;"></label>
                <label>Sorumlu kişi<br>
                    <select name="assignee_id"><option value="">—</option>@foreach ($employees->where('status', 'active') as $e)<option value="{{ $e->id }}">{{ $e->fullName() }}</option>@endforeach</select>
                </label>
                <label>Vade<br><input type="date" name="due_date" style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                <button type="submit" class="btn">Görev ekle</button>
            </form>
        @endif
    </div>

    @if ($isOff)
        <div class="card" style="padding: 8px 22px;">
            <h2 style="margin-top: 14px;">Zimmetler</h2>
            @if ($process->assets->isEmpty())
                <p class="muted">Zimmet kaydı yok.</p>
            @else
                <table>
                    <thead><tr><th>Zimmet</th><th>Teslim</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($process->assets as $a)
                            <tr>
                                <td>{{ $a->name }}</td>
                                <td>{{ $a->returned_at ? $a->returned_at->format('d.m.Y').' teslim alındı' : 'Bekliyor' }}</td>
                                <td style="white-space: nowrap;">
                                    @if ($canUpdate)
                                        <form method="POST" action="{{ route('hrm.surecler.assets.toggle', ['id' => $process->id, 'asset' => $a->id]) }}" class="inline">@csrf @method('PUT')<button type="submit" class="btn small ghost">{{ $a->returned_at ? 'Teslim edilmedi yap' : 'Teslim alındı' }}</button></form>
                                        <form method="POST" action="{{ route('hrm.surecler.assets.destroy', ['id' => $process->id, 'asset' => $a->id]) }}" class="inline" onsubmit="return confirm('Zimmet kaydı silinsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
            @if ($canUpdate)
                <form method="POST" action="{{ route('hrm.surecler.assets.store', ['id' => $process->id]) }}" style="display: flex; gap: 10px; align-items: end; margin: 14px 0;">
                    @csrf
                    <label>Yeni zimmet<br><input type="text" name="name" required maxlength="160" placeholder="Dizüstü bilgisayar" style="width: 260px;"></label>
                    <button type="submit" class="btn">Ekle</button>
                </form>
            @endif
        </div>
    @endif

    @if ($canCreate && $process->isOpen())
        <div class="card">
            <h2>Süreç bilgileri</h2>
            <form method="POST" action="{{ route('hrm.surecler.update', ['id' => $process->id]) }}">
                @csrf @method('PUT')
                <label style="display: block; margin-bottom: 12px;">Tarih<br><input type="date" name="process_date" value="{{ $process->process_date->toDateString() }}" required style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                @if ($isOff)
                    <label style="display: block; margin-bottom: 12px;">Ayrılma nedeni<br><input type="text" name="reason" value="{{ old('reason', $process->reason) }}" maxlength="255" style="width: 420px; max-width: 100%;"></label>
                    <label style="display: block; margin-bottom: 12px;">İş devri yapılacak personel<br>
                        <select name="handover_employee_id"><option value="">Seçilmedi</option>@foreach ($employees->where('status', 'active') as $e)<option value="{{ $e->id }}" @selected($process->handover_employee_id === $e->id)>{{ $e->fullName() }}</option>@endforeach</select>
                    </label>
                    @if ($canNotes)
                        <label style="display: block; margin-bottom: 12px;">Çıkış görüşmesi ve değerlendirme notları<br><textarea name="notes" rows="5" maxlength="5000" style="width: 560px; max-width: 100%;">{{ old('notes', $process->notes) }}</textarea></label>
                    @endif
                @endif
                <button type="submit" class="btn">Kaydet</button>
            </form>
        </div>

        <div class="card">
            <h2>Süreci sonuçlandır</h2>
            <form method="POST" action="{{ route('hrm.surecler.complete', ['id' => $process->id]) }}" style="display: flex; gap: 12px; flex-wrap: wrap; align-items: center; margin: 0;">
                @csrf
                @if ($isOff)
                    <label style="display: flex; gap: 6px; align-items: center;"><input type="checkbox" name="arsivle" value="1"> Personeli arşivle (kaydı silinmez, listede gizlenir)</label>
                @endif
                <button type="submit" class="btn accent">Süreci tamamla</button>
            </form>
            <form method="POST" action="{{ route('hrm.surecler.cancel', ['id' => $process->id]) }}" onsubmit="return confirm('Süreç iptal edilsin mi?')" style="margin: 10px 0 0;">
                @csrf <button type="submit" class="btn small danger">Süreci iptal et</button>
            </form>
        </div>
    @elseif ($isOff && $canNotes && ($process->notes || $process->reason || $process->handover))
        <div class="card">
            <h2>Ayrılış bilgileri</h2>
            @if ($process->reason)<p>Neden: {{ $process->reason }}</p>@endif
            @if ($process->handover)<p>İş devri: {{ $process->handover->fullName() }}</p>@endif
            @if ($process->notes)<p style="white-space: pre-wrap;">{{ $process->notes }}</p>@endif
        </div>
    @endif

    @if ($canDelete && $process->status === 'cancelled')
        <form method="POST" action="{{ route('hrm.surecler.destroy', ['id' => $process->id]) }}" onsubmit="return confirm('İptal edilmiş süreç silinsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Süreci sil</button></form>
    @endif
@endsection
