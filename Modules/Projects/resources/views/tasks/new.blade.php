@php($pri = \Modules\Projects\Models\Project::PRIORITY_LABELS)
<div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;">
    <span class="pj-pill" style="background:{{ $project->color }}22;color:{{ $project->color }};">{{ $project->name }}</span>
    <span class="pj-pill">Yeni görev</span>
    <button type="button" data-expand class="btn ghost small" style="margin-left:auto;">Genişlet ⤢</button>
    <button type="button" data-close class="btn ghost small">Kapat ✕</button>
</div>

<form method="POST" action="{{ route('projects.tasks.store', $board->id) }}">
    @csrf
    <label>Başlık<br><input type="text" name="title" required maxlength="200" style="width:100%;" autocomplete="off" autofocus></label>
    <label>Açıklama<br><textarea name="description" rows="5" maxlength="20000" style="width:100%;"></textarea></label>
    <label>Sütun<br>
        <select name="column_id">@foreach ($columns as $c)<option value="{{ $c->id }}" @selected($c->id === $columnId)>{{ $c->name }}</option>@endforeach</select>
    </label>
    <label>Sorumlu<br>
        <select name="assignee_membership_id">
            <option value="">Atanmadı</option>
            @foreach ($members as $m)<option value="{{ $m->membership_id }}">{{ $m->membership?->user?->name }}</option>@endforeach
        </select>
    </label>
    <label>Öncelik<br>
        <select name="priority">@foreach ($pri as $k => $l)<option value="{{ $k }}" @selected($k === 'normal')>{{ $l }}</option>@endforeach</select>
    </label>
    <label>Başlangıç<br><input type="date" name="start_date"></label>
    <label>Bitiş<br><input type="date" name="due_date"></label>
    <button class="btn accent" type="submit">Görevi Oluştur</button>
</form>
