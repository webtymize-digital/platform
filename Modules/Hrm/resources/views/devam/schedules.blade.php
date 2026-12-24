@extends('hrm::layout')

@section('title', 'Çalışma düzenleri')

@section('hrm')
    <div class="head"><h1>Çalışma düzenleri</h1></div>
    @include('hrm::devam.tabs')

    @php
        $form = function ($s = null) {
            return $s;
        };
    @endphp

    <div class="card">
        <h2>Düzen ekle</h2>
        <form method="POST" action="{{ route('hrm.devam.schedules.store') }}">
            @csrf
            @include('hrm::devam.schedule-fields', ['s' => null])
            <button type="submit" class="btn accent">Ekle</button>
        </form>
        <p class="muted" style="font-size: 13px;">Bitiş saati başlangıçtan küçükse gece vardiyası sayılır (ertesi gün biter). Geç kalma / erken çıkma toleransı aşılırsa puantaja yansır.</p>
    </div>

    @foreach ($schedules as $s)
        <div class="card">
            <h2>{{ $s->name }}
                @if ($s->is_default)<span class="pill active">Varsayılan</span>@endif
                @if (! $s->is_active)<span class="pill disabled">Pasif</span>@endif
                <span class="muted" style="font-size: 13px;">{{ $s->daysLabel() }} {{ $s->start_time }}–{{ $s->end_time }}{{ $s->isOvernight() ? ' (gece)' : '' }}</span>
            </h2>
            <form method="POST" action="{{ route('hrm.devam.schedules.update', ['id' => $s->id]) }}">
                @csrf @method('PUT')
                @include('hrm::devam.schedule-fields', ['s' => $s])
                <button type="submit" class="btn small">Kaydet</button>
            </form>
            <div style="display: flex; gap: 8px; margin-top: 8px;">
                @if ($s->is_active && ! $s->is_default)
                    <form method="POST" action="{{ route('hrm.devam.schedules.default', ['id' => $s->id]) }}" class="inline">@csrf @method('PUT')<button type="submit" class="btn small ghost">Varsayılan yap</button></form>
                @endif
                @if (! $s->is_default)
                    <form method="POST" action="{{ route('hrm.devam.schedules.toggle', ['id' => $s->id]) }}" class="inline">@csrf @method('PUT')<button type="submit" class="btn small ghost">{{ $s->is_active ? 'Pasif yap' : 'Aktif yap' }}</button></form>
                @endif
            </div>
        </div>
    @endforeach

    <div class="card">
        <h2>Düzen ata</h2>
        <p class="muted" style="font-size: 13px; margin-top: 0;">Atama yoksa firmanın varsayılan düzeni geçerlidir. Personel ataması departman atamasından, departman ataması varsayılandan önce gelir. Atamalar tarihe göredir; eski atamalar silinmez.</p>
        <form method="POST" action="{{ route('hrm.devam.schedules.assign') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0;">
            @csrf
            <label>Kime<br>
                <select name="target_type" id="tt" onchange="document.getElementById('dep').style.display=this.value==='department'?'':'none';document.getElementById('emp').style.display=this.value==='employee'?'':'none';document.getElementById('dep').disabled=this.value!=='department';document.getElementById('emp').disabled=this.value!=='employee';">
                    <option value="department">Departman</option><option value="employee">Personel</option>
                </select>
            </label>
            <label>Hedef<br>
                <select name="target_id" id="dep">@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>
                <select name="target_id" id="emp" style="display: none;" disabled>@foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->fullName() }}</option>@endforeach</select>
            </label>
            <label>Düzen<br><select name="schedule_id" required>@foreach ($schedules->where('is_active', true) as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></label>
            <label>Geçerlilik başlangıcı<br><input type="date" name="valid_from" value="{{ now()->toDateString() }}" required style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
            <button type="submit" class="btn">Ata</button>
        </form>
    </div>

    <div class="card" style="padding: 8px 22px;">
        <h2 style="margin-top: 14px;">Atamalar</h2>
        @if ($assignments->isEmpty())
            <p class="muted">Atama yok.</p>
        @else
            <table>
                <thead><tr><th>Hedef</th><th>Düzen</th><th>Başlangıç</th><th></th></tr></thead>
                <tbody>
                    @foreach ($assignments as $a)
                        <tr>
                            <td>{{ $a->target_type === 'department' ? 'Departman' : 'Personel' }}: {{ $targetNames[$a->target_type][$a->target_id] ?? '—' }}</td>
                            <td>{{ $a->schedule->name }}</td>
                            <td>{{ $a->valid_from->format('d.m.Y') }}</td>
                            <td><form method="POST" action="{{ route('hrm.devam.schedules.unassign', ['id' => $a->id]) }}" class="inline" onsubmit="return confirm('Atama kaldırılsın mı?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Kaldır</button></form></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
