<dl class="cr-dl">
    <dt>Şirket</dt><dd>@if ($contact->company)<a href="{{ route('crm.companies.show', $contact->company_id) }}">{{ $contact->company->name }}</a>@else — @endif</dd>
    <dt>Ünvan</dt><dd>{{ $contact->position ?: '—' }}</dd>
    <dt>E-posta</dt><dd>{{ $contact->email ?: '—' }}</dd>
    <dt>Telefon</dt><dd>{{ $contact->phone ?: '—' }}</dd>
    <dt>Alternatif iletişim</dt><dd>{{ $contact->alt_contact ?: '—' }}</dd>
    <dt>Konum</dt><dd>{{ collect([$contact->city, $contact->country])->filter()->implode(', ') ?: '—' }}</dd>
    <dt>Adres</dt><dd>{{ $contact->address ?: '—' }}</dd>
    <dt>Sorumlu</dt><dd>{{ $contact->owner?->user?->name ?: '—' }}</dd>
    <dt>Etiketler</dt><dd>@forelse ($contact->labels ?? [] as $l)<span class="cr-pill">{{ $l }}</span>@empty — @endforelse</dd>
    <dt>Notlar</dt><dd style="white-space:pre-line;">{{ $contact->notes ?: '—' }}</dd>
    <dt>Oluşturulma</dt><dd>{{ $contact->created_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</dd>
</dl>
@if ($canEdit)
    <div class="cr-actions">
        <a class="btn accent" href="{{ route('crm.contacts.edit', $contact->id) }}">Düzenle</a>
        <form method="POST" action="{{ route('crm.contacts.archive', $contact->id) }}">@csrf<button class="btn" type="submit">{{ $contact->archived_at ? 'Geri Al' : 'Arşivle' }}</button></form>
        @if ($isAdmin)
            <form method="POST" action="{{ route('crm.contacts.destroy', $contact->id) }}" onsubmit="return confirm('Kişi kalıcı olarak silinsin mi?')">@csrf @method('DELETE')<button class="btn" type="submit" style="color:var(--danger);">Sil</button></form>
        @endif
    </div>
@endif
@include('crm::partials.timeline', ['relType' => 'contact', 'rel' => $contact])
