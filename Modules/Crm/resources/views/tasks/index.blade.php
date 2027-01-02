@extends('crm::layout')

@section('title', 'Görevler')

@section('crm')
    <div class="head">
        <h1>Görevler</h1>
        @if ($canWrite)<a class="btn accent" href="{{ route('crm.tasks.create') }}">Yeni Görev</a>@endif
    </div>

    <form method="GET" class="cr-toolbar">
        <input type="search" name="q" value="{{ $q }}" placeholder="Görev ara…">
        <select name="durum" onchange="this.form.submit()">
            <option value="acik" @selected($durum === 'acik')>Açık görevler</option>
            <option value="gecikmis" @selected($durum === 'gecikmis')>Geciken</option>
            @foreach (\Modules\Crm\Models\Task::STATUSES as $k => $l)<option value="{{ $k }}" @selected($durum === $k)>{{ $l }}</option>@endforeach
            <option value="hepsi" @selected($durum === 'hepsi')>Tümü</option>
        </select>
        <select name="oncelik" onchange="this.form.submit()"><option value="">Tüm öncelikler</option>@foreach (\Modules\Crm\Models\Task::PRIORITIES as $k => $l)<option value="{{ $k }}" @selected(request('oncelik') === $k)>{{ $l }}</option>@endforeach</select>
        <select name="benim" onchange="this.form.submit()"><option value="">Tüm görevler</option><option value="1" @selected(request('benim') === '1')>Bana atananlar</option></select>
        @if ($owners->isNotEmpty())
            <select name="sorumlu" onchange="this.form.submit()"><option value="">Tüm sorumlular</option>@foreach ($owners as $m)<option value="{{ $m->id }}" @selected((string) request('sorumlu') === (string) $m->id)>{{ $m->user->name }}</option>@endforeach</select>
        @endif
        <button class="btn ghost small" type="submit">Ara</button>
    </form>

    @if ($tasks->isEmpty())
        <div class="card cr-empty">Görev bulunamadı.</div>
    @else
        <div class="card" style="padding:0;overflow-x:auto;">
            <table class="cr-table">
                <thead><tr><th>Görev</th><th>Durum</th><th>Öncelik</th><th>Bitiş</th><th>Bağlı kayıt</th><th>Sorumlu</th></tr></thead>
                <tbody>
                @foreach ($tasks as $t)
                    @php $rel = $t->related_type ? ($related[$t->related_type][$t->related_id] ?? null) : null; @endphp
                    <tr class="cr-row" data-panel="{{ route('crm.tasks.show', [$t->id, 'panel' => 1]) }}">
                        <td><a class="cr-name" href="{{ route('crm.tasks.show', $t->id) }}" @if ($t->isDone()) style="text-decoration:line-through;opacity:.6;" @endif>{{ $t->title }}</a></td>
                        <td><span class="cr-pill @if ($t->isDone()) off @endif">{{ $t->statusLabel() }}</span></td>
                        <td>{{ $t->priorityLabel() }}</td>
                        <td @if ($t->isOverdue()) style="color:var(--danger);font-weight:600;" @endif>{{ $t->due_at?->timezone('Europe/Istanbul')->format('d.m.Y H:i') ?: '—' }}</td>
                        <td>@if ($rel)<a href="{{ $rel['url'] }}">{{ \Modules\Crm\Support\Related::label($t->related_type) }}: {{ $rel['name'] }}</a>@else — @endif</td>
                        <td>{{ $t->owner?->user?->name }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div style="margin-top:14px;">{{ $tasks->links() }}</div>
    @endif
@endsection
