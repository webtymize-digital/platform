<dl class="cr-dl">
    <dt>Satış hattı</dt><dd>{{ $opp->pipeline?->name }}</dd>
    <dt>Aşama</dt><dd><span class="cr-pill">{{ $opp->stage?->name }}</span></dd>
    <dt>Tutar</dt><dd>{{ $opp->amountLabel() }}</dd>
    <dt>Olasılık</dt><dd>{{ $opp->probability !== null ? '%'.$opp->probability : '—' }}</dd>
    <dt>Kaynak</dt><dd>{{ $opp->source?->name ?: '—' }}</dd>
    <dt>Beklenen kapanış</dt><dd>{{ $opp->expected_close_date?->format('d.m.Y') ?: '—' }}</dd>
    <dt>Şirket</dt><dd>@if ($opp->company)<a href="{{ route('crm.companies.show', $opp->company_id) }}">{{ $opp->company->name }}</a>@else — @endif</dd>
    <dt>Kişi</dt><dd>@if ($opp->contact)<a href="{{ route('crm.contacts.show', $opp->contact_id) }}">{{ $opp->contact->fullName() }}</a>@else — @endif</dd>
    @if ($opp->lead)<dt>Potansiyel</dt><dd><a href="{{ route('crm.leads.show', $opp->lead_id) }}">{{ $opp->lead->fullName() }}</a></dd>@endif
    <dt>Sorumlu</dt><dd>{{ $opp->owner?->user?->name ?: '—' }}</dd>
    <dt>Notlar</dt><dd style="white-space:pre-line;">{{ $opp->notes ?: '—' }}</dd>
    <dt>Oluşturulma</dt><dd>{{ $opp->created_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</dd>
    @if ($opp->closed_at)<dt>Kapanış</dt><dd>{{ $opp->closed_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</dd>@endif
</dl>
@if ($canEdit)
    <form method="POST" action="{{ route('crm.opportunities.move', $opp->id) }}" class="cr-toolbar" style="margin-top:18px;">
        @csrf
        <select name="stage_id">@foreach ($stages as $s)<option value="{{ $s->id }}" @selected($s->id === $opp->stage_id)>{{ $s->name }}</option>@endforeach</select>
        <button class="btn small" type="submit">Aşamayı Değiştir</button>
    </form>
    <div class="cr-actions">
        <a class="btn accent" href="{{ route('crm.opportunities.edit', $opp->id) }}">Düzenle</a>
        <form method="POST" action="{{ route('crm.opportunities.archive', $opp->id) }}">@csrf<button class="btn" type="submit">{{ $opp->archived_at ? 'Geri Al' : 'Arşivle' }}</button></form>
        @if ($isAdmin)
            <form method="POST" action="{{ route('crm.opportunities.destroy', $opp->id) }}" onsubmit="return confirm('Fırsat kalıcı olarak silinsin mi?')">@csrf @method('DELETE')<button class="btn" type="submit" style="color:var(--danger);">Sil</button></form>
        @endif
    </div>
@endif
@include('crm::partials.timeline', ['relType' => 'opportunity', 'rel' => $opp])
