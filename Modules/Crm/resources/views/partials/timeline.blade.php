@php
    $tl = \Modules\Crm\Support\Timeline::for($relType, $rel);
    $canAct = app(\Modules\Crm\Support\CrmAccess::class)->canWrite();
    $isAdminTl = app(\Modules\Crm\Support\CrmAccess::class)->isAdmin();
    $myId = app(\Modules\Crm\Support\CrmAccess::class)->membershipId();
    $toDefault = in_array($relType, ['company', 'contact', 'lead'], true) ? ($rel->email ?? '') : ($rel->contact?->email ?: ($rel->company?->email ?? ''));
@endphp

@if ($tl['opportunities']->isNotEmpty())
    <h3 style="margin:22px 0 8px;">Fırsatlar ({{ $tl['opportunities']->count() }})</h3>
    @foreach ($tl['opportunities'] as $o)
        <div style="padding:7px 0;border-bottom:1px solid #f0f0f5;"><a class="cr-name" href="{{ route('crm.opportunities.show', $o->id) }}">{{ $o->name }}</a> <span class="cr-pill">{{ $o->stage?->name }}</span> <span class="muted" style="font-size:13px;">{{ $o->amountLabel() }}</span></div>
    @endforeach
@endif

<h3 style="margin:22px 0 8px;">Görevler ({{ $tl['tasks']->count() }})</h3>
@forelse ($tl['tasks'] as $t)
    <div style="padding:7px 0;border-bottom:1px solid #f0f0f5;display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
        <a class="cr-name" href="{{ route('crm.tasks.show', $t->id) }}" @if ($t->isDone()) style="text-decoration:line-through;opacity:.6;" @endif>{{ $t->title }}</a>
        <span class="cr-pill @if ($t->isDone()) off @endif">{{ $t->statusLabel() }}</span>
        @if ($t->due_at)<span style="font-size:13px;@if ($t->isOverdue()) color:var(--danger); @endif">{{ $t->due_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</span>@endif
        <span class="muted" style="font-size:13px;">{{ $t->owner?->user?->name }}</span>
    </div>
@empty
    <div class="muted" style="font-size:14px;">Bu kayıt için görev yok.</div>
@endforelse
@if ($canAct)<div style="margin-top:8px;"><a class="btn small" href="{{ route('crm.tasks.create', ['tur' => $relType, 'kayit' => $rel->id]) }}">Görev Ekle</a></div>@endif

@if ($canAct)
    <details style="margin-top:22px;">
        <summary style="cursor:pointer;font-weight:700;color:var(--primary);">Aktivite Ekle</summary>
        <form method="POST" action="{{ route('crm.activities.store') }}" class="cr-form">
            @csrf
            <input type="hidden" name="related_type" value="{{ $relType }}"><input type="hidden" name="related_id" value="{{ $rel->id }}">
            <div class="cr-grid2">
                <label>Tür<select name="type">@foreach (\Modules\Crm\Models\Activity::TYPES as $k => $l)@unless ($k === 'email')<option value="{{ $k }}">{{ $l }}</option>@endunless @endforeach</select></label>
                <label>Tarih ve saat<input type="datetime-local" name="occurred_at" value="{{ now('Europe/Istanbul')->format('Y-m-d\TH:i') }}"></label>
            </div>
            <label>Konu<input type="text" name="subject" required maxlength="200"></label>
            <label>Ayrıntı<textarea name="body" rows="3" maxlength="5000"></textarea></label>
            <div class="cr-actions"><button class="btn accent" type="submit">Ekle</button></div>
        </form>
    </details>

    <details style="margin-top:14px;" @if (session('error')) open @endif>
        <summary style="cursor:pointer;font-weight:700;color:var(--primary);">E-posta Gönder</summary>
        <form method="POST" action="{{ route('crm.email.send') }}" class="cr-form">
            @csrf
            <input type="hidden" name="related_type" value="{{ $relType }}"><input type="hidden" name="related_id" value="{{ $rel->id }}">
            @if ($tl['templates']->isNotEmpty())
                <label>Şablon
                    <select onchange="var o=this.selectedOptions[0],f=this.form;f.querySelector('[name=subject]').value=o.dataset.subject||'';f.querySelector('[name=body]').value=o.dataset.body||'';"><option value="">Şablonsuz</option>@foreach ($tl['templates'] as $tp)<option value="{{ $tp->id }}" data-subject="{{ $tp->subject }}" data-body="{{ $tp->body }}">{{ $tp->name }}</option>@endforeach</select>
                </label>
            @endif
            <label>Alıcı<input type="email" name="to" value="{{ old('to', $toDefault) }}" required maxlength="200"></label>
            <label>Konu<input type="text" name="subject" value="{{ old('subject') }}" required maxlength="200"></label>
            <label>Mesaj<textarea name="body" rows="6" required maxlength="10000">{{ old('body') }}</textarea></label>
            <div class="muted" style="font-size:12px;margin-top:4px;">{ad}, {soyad}, {sirket} ve {gonderen} alanları gönderirken doldurulur. Yanıtlar size gelir.</div>
            <div class="cr-actions"><button class="btn accent" type="submit">Gönder</button></div>
        </form>
    </details>
@endif

<h3 style="margin:22px 0 8px;">Aktiviteler ({{ $tl['activities']->count() }})</h3>
@forelse ($tl['activities'] as $a)
    <div style="padding:9px 0;border-bottom:1px solid #f0f0f5;">
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
            <span class="cr-pill">{{ $a->typeLabel() }}</span>
            @if ($a->type === 'email' && $a->status === 'failed')<span class="cr-pill" style="background:#fbe7e5;color:var(--danger);">Gönderilemedi</span>@elseif ($a->type === 'email' && $a->status === 'sent')<span class="cr-pill">Gönderildi</span>@endif
            <strong style="font-size:14px;">{{ $a->subject }}</strong>
            <span class="muted" style="font-size:12px;">{{ $a->occurred_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }} · {{ $a->author?->user?->name }}@if ($a->to_email) · {{ $a->to_email }}@endif</span>
            @if ($isAdminTl || ($canAct && (int) $a->created_by_membership_id === (int) $myId))
                <form method="POST" action="{{ route('crm.activities.destroy', $a->id) }}" style="margin-left:auto;" onsubmit="return confirm('Aktivite silinsin mi?')">@csrf @method('DELETE')<button class="btn small" type="submit" style="color:var(--danger);">Sil</button></form>
            @endif
        </div>
        @if ($a->body)<div style="white-space:pre-line;font-size:13px;color:#444;margin-top:4px;">{{ $a->body }}</div>@endif
    </div>
@empty
    <div class="muted" style="font-size:14px;">Henüz aktivite yok.</div>
@endforelse
