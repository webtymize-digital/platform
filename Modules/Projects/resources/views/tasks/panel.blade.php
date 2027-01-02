@php($pri = \Modules\Projects\Models\Project::PRIORITY_LABELS)
<div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;">
    <span class="pj-pill" style="background:{{ $project->color }}22;color:{{ $project->color }};">{{ $project->name }}</span>
    <span class="pj-pill">{{ $task->column->name }}</span>
    <button type="button" data-expand class="btn ghost small" style="margin-left:auto;">Genişlet ⤢</button>
    <button type="button" data-close class="btn ghost small">Kapat ✕</button>
</div>

@if ($panelError)<div class="kb-err">{{ $panelError }}</div>@endif

<form method="POST" action="{{ route('projects.tasks.update', $task->id) }}">
    @csrf @method('PUT')
    <label>Başlık<br><input type="text" name="title" value="{{ $task->title }}" required maxlength="200" style="width:100%;" @disabled(! $canWork)></label>
    <label>Açıklama<br><textarea name="description" rows="5" maxlength="20000" style="width:100%;" @disabled(! $canWork)>{{ $task->description }}</textarea></label>
    <label>Sütun<br>
        <select name="column_id" @disabled(! $canWork)>@foreach ($columns as $c)<option value="{{ $c->id }}" @selected($c->id === $task->column_id)>{{ $c->name }}</option>@endforeach</select>
    </label>
    <label>Sorumlu<br>
        <select name="assignee_membership_id" @disabled(! $canWork)>
            <option value="">Atanmadı</option>
            @foreach ($members as $m)<option value="{{ $m->membership_id }}" @selected($m->membership_id === $task->assignee_membership_id)>{{ $m->membership?->user?->name }}</option>@endforeach
        </select>
    </label>
    <label>Öncelik<br>
        <select name="priority" @disabled(! $canWork)>@foreach ($pri as $k => $l)<option value="{{ $k }}" @selected($task->priority === $k)>{{ $l }}</option>@endforeach</select>
    </label>
    <label>Başlangıç<br><input type="date" name="start_date" value="{{ $task->start_date?->format('Y-m-d') }}" @disabled(! $canWork)></label>
    <label>Bitiş<br><input type="date" name="due_date" value="{{ $task->due_date?->format('Y-m-d') }}" @disabled(! $canWork)></label>
    @if ($canWork)<button class="btn accent" type="submit">Kaydet</button>@endif
</form>

@if ($task->labels)<div style="margin-top:14px;display:flex;gap:6px;flex-wrap:wrap;">@foreach ($task->labels as $l)<span class="pj-pill">{{ $l }}</span>@endforeach</div>@endif
@if ($task->legacy_assignee)<p class="muted" style="font-size:13px;margin:10px 0 0;">Kanboard'da atanan: {{ $task->legacy_assignee }} (bu firmada eşleşen hesabı yok)</p>@endif
@if ($task->legacy_files)<details style="margin-top:10px;"><summary class="muted" style="cursor:pointer;font-size:13px;">Aktarılmamış eski ekler ({{ count($task->legacy_files) }}) · Kanboard'da kaldı</summary><ul style="font-size:13px;">@foreach ($task->legacy_files as $f)<li>{{ $f }}</li>@endforeach</ul></details>@endif

<h3 style="margin:24px 0 8px;">Ekler @if ($task->files->count())<span class="muted" style="font-weight:400;font-size:13px;">· {{ $task->files->count() }}</span>@endif</h3>
@forelse ($task->files->sortByDesc('id') as $f)
    <div style="display:flex;gap:8px;align-items:center;padding:5px 0;border-bottom:1px solid #f0f0f5;">
        <a href="{{ route('files.download', $f->id) }}" style="flex:1;word-break:break-all;">{{ $f->original_name }}</a>
        <span class="muted" style="font-size:12px;white-space:nowrap;">{{ $f->humanSize() }}</span>
        @if ($deletableFiles[$f->id] ?? false)
            <form method="POST" action="{{ route('files.destroy', $f->id) }}" data-full="1" data-confirm="Dosya silinsin mi?" style="margin:0;">@csrf @method('DELETE')<button class="btn danger small" type="submit">Sil</button></form>
        @endif
    </div>
@empty
    <p class="muted" style="margin:0 0 6px;">Henüz ek yok.</p>
@endforelse
@if ($canWork)
    <form method="POST" action="{{ route('projects.files.store', $task->id) }}" enctype="multipart/form-data" class="pj-inline" style="margin-top:8px;">@csrf
        <input type="file" name="dosya" required style="flex:1;max-width:100%;"><button class="btn small" type="submit">Yükle</button>
    </form>
    <div class="muted" style="font-size:12px;margin-top:4px;">En fazla 10 MB · pdf, resim, ofis dosyaları, txt, csv, zip</div>
@endif

<h3 style="margin:24px 0 8px;">Alt Görevler @if ($task->subtasks->count())<span class="muted" style="font-weight:400;font-size:13px;">· %{{ $task->progress() }}</span>@endif</h3>
@if ($task->subtasks->count())<div class="kb-bar" style="height:6px;margin:0 0 10px;"><i style="width: {{ $task->progress() }}%"></i></div>@endif
@foreach ($task->subtasks as $s)
    <div style="display:flex;gap:8px;align-items:center;padding:5px 0;">
        <form method="POST" action="{{ route('projects.subtasks.toggle', $s->id) }}" style="margin:0;">@csrf<button type="submit" class="btn small {{ $s->done_at ? '' : 'ghost' }}" @disabled(! $canWork) style="min-width:34px;">{{ $s->done_at ? '✓' : '○' }}</button></form>
        <span style="flex:1;{{ $s->done_at ? 'text-decoration:line-through;color:var(--muted);' : '' }}">{{ $s->title }}</span>
        @if ($canWork)<form method="POST" action="{{ route('projects.subtasks.destroy', $s->id) }}" style="margin:0;">@csrf @method('DELETE')<button class="btn danger small" type="submit">Sil</button></form>@endif
    </div>
@endforeach
@if ($canWork)
    <form method="POST" action="{{ route('projects.subtasks.store', $task->id) }}" class="pj-inline" style="display:flex;margin-top:8px;">@csrf
        <input type="text" name="title" placeholder="Alt görev ekle" required maxlength="200" style="flex:1;"><button class="btn small" type="submit">Ekle</button>
    </form>
@endif

<h3 style="margin:24px 0 8px;">Yorumlar</h3>
@forelse ($task->comments as $c)
    <div data-comment style="background:#f6f6fb;border-radius:12px;padding:10px 12px;margin-bottom:8px;">
        <div style="display:flex;gap:8px;font-size:13px;align-items:center;"><b>{{ $c->author?->user?->name ?? $c->legacy_author ?? 'Kanboard' }}</b><span class="muted">{{ $c->created_at?->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</span>
            <span style="margin:0 0 0 auto;display:flex;gap:6px;">
                @if ($canWork && $c->membership_id !== null && $c->membership_id === $myId)
                    <button type="button" class="btn ghost small" onclick="var w=this.closest('[data-comment]');w.querySelector('[data-view]').hidden=true;w.querySelector('[data-edit]').hidden=false;">Düzenle</button>
                @endif
                @if ($c->membership_id === $myId || $canManage)
                    <form method="POST" action="{{ route('projects.comments.destroy', $c->id) }}" style="margin:0;" data-confirm="Yorum silinsin mi?">@csrf @method('DELETE')<button class="btn danger small" type="submit">Sil</button></form>
                @endif
            </span>
        </div>
        <div data-view style="white-space:pre-line;margin-top:4px;">{{ $c->body }}</div>
        @if ($canWork && $c->membership_id !== null && $c->membership_id === $myId)
            <form data-edit hidden method="POST" action="{{ route('projects.comments.update', $c->id) }}" style="margin-top:6px;">@csrf @method('PUT')
                <textarea name="body" rows="3" required maxlength="5000" style="width:100%;">{{ $c->body }}</textarea>
                <button class="btn small" type="submit">Kaydet</button>
                <button class="btn ghost small" type="button" onclick="var w=this.closest('[data-comment]');w.querySelector('[data-edit]').hidden=true;w.querySelector('[data-view]').hidden=false;">Vazgeç</button>
            </form>
        @endif
    </div>
@empty
    <p class="muted">Henüz yorum yok.</p>
@endforelse
@if ($canWork)
    <form method="POST" action="{{ route('projects.comments.store', $task->id) }}">@csrf
        <textarea name="body" rows="3" required maxlength="5000" placeholder="Yorum yaz…" style="width:100%;"></textarea>
        <button class="btn small" type="submit">Yorum Ekle</button>
    </form>
@endif

<h3 style="margin:24px 0 8px;">Geçmiş</h3>
<ul class="pj-feed">
    @forelse ($activities as $a)<li>{{ $a->actor_name ?? 'Sistem' }} · {{ $a->summary }}<small>{{ $a->created_at?->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</small></li>@empty<li class="muted">Kayıt yok.</li>@endforelse
</ul>

@if ($canWork)
    <form method="POST" action="{{ route('projects.tasks.destroy', $task->id) }}" data-full="1" data-confirm="Görev kalıcı olarak silinsin mi?" style="margin-top:20px;">@csrf @method('DELETE')<button class="btn danger" type="submit">Görevi Sil</button></form>
@endif
