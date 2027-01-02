@php $rel = $task->related_type ? ($related[$task->related_type][$task->related_id] ?? null) : null; @endphp
<dl class="cr-dl">
    <dt>Durum</dt><dd><span class="cr-pill @if ($task->isDone()) off @endif">{{ $task->statusLabel() }}</span></dd>
    <dt>Öncelik</dt><dd>{{ $task->priorityLabel() }}</dd>
    <dt>Başlangıç</dt><dd>{{ $task->start_at?->timezone('Europe/Istanbul')->format('d.m.Y H:i') ?: '—' }}</dd>
    <dt>Bitiş</dt><dd @if ($task->isOverdue()) style="color:var(--danger);font-weight:600;" @endif>{{ $task->due_at?->timezone('Europe/Istanbul')->format('d.m.Y H:i') ?: '—' }}@if ($task->isOverdue()) (gecikti)@endif</dd>
    <dt>Hatırlatma</dt><dd>{{ $task->remind_at?->timezone('Europe/Istanbul')->format('d.m.Y H:i') ?: '—' }}</dd>
    <dt>Bağlı kayıt</dt><dd>@if ($rel)<a href="{{ $rel['url'] }}">{{ \Modules\Crm\Support\Related::label($task->related_type) }}: {{ $rel['name'] }}</a>@else — @endif</dd>
    <dt>Sorumlu</dt><dd>{{ $task->owner?->user?->name ?: '—' }}</dd>
    <dt>Açıklama</dt><dd style="white-space:pre-line;">{{ $task->description ?: '—' }}</dd>
    <dt>Oluşturulma</dt><dd>{{ $task->created_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</dd>
    @if ($task->completed_at)<dt>Tamamlanma</dt><dd>{{ $task->completed_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</dd>@endif
</dl>
@if ($canEdit)
    <form method="POST" action="{{ route('crm.tasks.status', $task->id) }}" class="cr-toolbar" style="margin-top:18px;">
        @csrf
        <select name="status">@foreach (\Modules\Crm\Models\Task::STATUSES as $k => $l)<option value="{{ $k }}" @selected($task->status === $k)>{{ $l }}</option>@endforeach</select>
        <button class="btn small" type="submit">Durumu Değiştir</button>
    </form>
    <div class="cr-actions">
        <a class="btn accent" href="{{ route('crm.tasks.edit', $task->id) }}">Düzenle</a>
        @if ($isAdmin)
            <form method="POST" action="{{ route('crm.tasks.destroy', $task->id) }}" onsubmit="return confirm('Görev kalıcı olarak silinsin mi?')">@csrf @method('DELETE')<button class="btn" type="submit" style="color:var(--danger);">Sil</button></form>
        @endif
    </div>
@endif
