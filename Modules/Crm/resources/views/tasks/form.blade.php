@extends('crm::layout')

@section('title', $task->exists ? 'Görevi Düzenle' : 'Yeni Görev')

@section('crm')
    @php
        $rel = $task->related_type ? ($related[$task->related_type][$task->related_id] ?? null) : null;
        $dt = fn ($v) => $v?->timezone('Europe/Istanbul')->format('Y-m-d\TH:i');
    @endphp
    <div class="head"><h1>{{ $task->exists ? 'Görevi Düzenle' : 'Yeni Görev' }}</h1><a class="btn ghost" href="{{ $task->exists ? route('crm.tasks.show', $task->id) : route('crm.tasks.index') }}">Vazgeç</a></div>
    @if ($errors->any())<div class="alert" style="background:#fbe7e5;color:var(--danger);">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <div class="card cr-form" style="max-width: 860px;">
        <form method="POST" action="{{ $task->exists ? route('crm.tasks.update', $task->id) : route('crm.tasks.store') }}">
            @csrf @if ($task->exists) @method('PUT') @endif
            <label>Görev<input type="text" name="title" value="{{ old('title', $task->title) }}" required maxlength="200"></label>
            <div class="cr-grid2">
                <label>Durum<select name="status">@foreach (\Modules\Crm\Models\Task::STATUSES as $k => $l)<option value="{{ $k }}" @selected(old('status', $task->status) === $k)>{{ $l }}</option>@endforeach</select></label>
                <label>Sorumlu<select name="owner_membership_id">@foreach ($owners as $m)<option value="{{ $m->id }}" @selected((int) old('owner_membership_id', $task->owner_membership_id) === $m->id)>{{ $m->user->name }}</option>@endforeach</select></label>
                <label>Öncelik<select name="priority">@foreach (\Modules\Crm\Models\Task::PRIORITIES as $k => $l)<option value="{{ $k }}" @selected(old('priority', $task->priority ?: 'normal') === $k)>{{ $l }}</option>@endforeach</select></label>
                <label>Başlangıç tarihi ve saati<input type="datetime-local" name="start_at" value="{{ old('start_at', $dt($task->start_at)) }}"></label>
                <label>Bitiş tarihi ve saati<input type="datetime-local" name="due_at" value="{{ old('due_at', $dt($task->due_at)) }}"></label>
                <label>Hatırlatma zamanı<input type="datetime-local" name="remind_at" value="{{ old('remind_at', $dt($task->remind_at)) }}"></label>
            </div>
            @if ($task->related_type && $task->related_id)
                <input type="hidden" name="related_type" value="{{ old('related_type', $task->related_type) }}">
                <input type="hidden" name="related_id" value="{{ old('related_id', $task->related_id) }}">
                <div style="margin-top:12px;font-size:14px;">Bağlı kayıt: @if ($rel)<a href="{{ $rel['url'] }}">{{ \Modules\Crm\Support\Related::label($task->related_type) }}: {{ $rel['name'] }}</a>@else <span class="muted">görüntüleme yetkiniz yok</span>@endif</div>
            @endif
            <label>Açıklama<textarea name="description" rows="4" maxlength="5000">{{ old('description', $task->description) }}</textarea></label>
            <div class="cr-actions"><button type="submit" class="btn accent" style="min-width:110px;">Kaydet</button></div>
        </form>
    </div>
@endsection
