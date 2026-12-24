@extends('hrm::layout')

@section('title', 'İşe başlama ve ayrılma')

@section('hrm')
    <div class="head">
        <h1>İşe Başlama ve İşten Ayrılma</h1>
        @if ($canCreate)
            <a href="{{ route('hrm.surecler.create') }}" class="btn accent">Yeni süreç</a>
        @endif
    </div>
    @include('hrm::surecler.tabs')

    <div class="card">
        <form method="GET" action="{{ route('hrm.surecler.index') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0;">
            <label>Tür<br>
                <select name="tur">
                    <option value="all" @selected($filters['kind'] === 'all')>Tümü</option>
                    @foreach (\Modules\Hrm\Models\HrmProcess::KINDS as $key => $label)
                        <option value="{{ $key }}" @selected($filters['kind'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Durum<br>
                <select name="durum">
                    <option value="all" @selected($filters['status'] === 'all')>Tümü</option>
                    @foreach (\Modules\Hrm\Models\HrmProcess::STATUS_LABELS as $key => $label)
                        <option value="{{ $key }}" @selected($filters['status'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="btn">Filtrele</button>
        </form>
    </div>

    <div class="card" style="padding: 8px 22px;">
        @if ($processes->isEmpty())
            <p class="muted" style="padding: 14px 0;">Kayıtlı süreç yok.</p>
        @else
            <table>
                <thead><tr><th>Personel</th><th>Tür</th><th>Tarih</th><th>İlerleme</th><th>Durum</th><th></th></tr></thead>
                <tbody>
                    @foreach ($processes as $p)
                        <tr>
                            <td>{{ $p->employee->fullName() }}<br><span class="muted" style="font-size: 12px;">{{ $p->employee->employee_number }}</span></td>
                            <td>{{ \Modules\Hrm\Models\HrmProcess::KINDS[$p->kind] }}</td>
                            <td>{{ $p->process_date->format('d.m.Y') }}</td>
                            <td>{{ $p->done_tasks_count }}/{{ $p->tasks_count }} görev (%{{ $p->progress() }})</td>
                            <td><span class="pill {{ $p->status === 'done' ? 'active' : ($p->status === 'open' ? 'role' : 'disabled') }}">{{ \Modules\Hrm\Models\HrmProcess::STATUS_LABELS[$p->status] }}</span></td>
                            <td><a href="{{ route('hrm.surecler.show', ['id' => $p->id]) }}" class="btn small ghost">Aç</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div style="padding: 10px 0;">{{ $processes->links() }}</div>
        @endif
    </div>
@endsection
