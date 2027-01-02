<dl class="cr-dl">
    <dt>Kategori</dt><dd>{{ $company->category?->name ?: '—' }}</dd>
    <dt>Sektör</dt><dd>{{ $company->sector?->name ?: '—' }}</dd>
    <dt>Web sitesi</dt><dd>{{ $company->website ?: '—' }}</dd>
    <dt>Telefon</dt><dd>{{ $company->phone ?: '—' }}</dd>
    <dt>E-posta</dt><dd>{{ $company->email ?: '—' }}</dd>
    <dt>Konum</dt><dd>{{ collect([$company->city, $company->country])->filter()->implode(', ') ?: '—' }}</dd>
    <dt>Adres</dt><dd>{{ $company->address ?: '—' }}</dd>
    <dt>Sorumlu</dt><dd>{{ $company->owner?->user?->name ?: '—' }}</dd>
    <dt>Etiketler</dt><dd>@forelse ($company->labels ?? [] as $l)<span class="cr-pill">{{ $l }}</span>@empty — @endforelse</dd>
    <dt>Notlar</dt><dd style="white-space:pre-line;">{{ $company->notes ?: '—' }}</dd>
    <dt>Oluşturulma</dt><dd>{{ $company->created_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</dd>
</dl>
<h3 style="margin:22px 0 8px;">Kişiler ({{ $contacts->count() }})</h3>
@forelse ($contacts as $p)
    <div style="padding:7px 0;border-bottom:1px solid #f0f0f5;"><a class="cr-name" href="{{ route('crm.contacts.show', $p->id) }}">{{ $p->fullName() }}</a> <span class="muted" style="font-size:13px;">{{ $p->position }}</span></div>
@empty
    <div class="muted" style="font-size:14px;">Bu şirkete bağlı kişi yok.</div>
@endforelse
@if ($canEdit)
    <div class="cr-actions">
        <a class="btn accent" href="{{ route('crm.companies.edit', $company->id) }}">Düzenle</a>
        <a class="btn" href="{{ route('crm.contacts.create', ['sirket' => $company->id]) }}">Kişi Ekle</a>
        <a class="btn" href="{{ route('crm.opportunities.create', ['sirket' => $company->id]) }}">Fırsat Ekle</a>
        <form method="POST" action="{{ route('crm.companies.archive', $company->id) }}">@csrf<button class="btn" type="submit">{{ $company->archived_at ? 'Geri Al' : 'Arşivle' }}</button></form>
        @if ($isAdmin)
            <form method="POST" action="{{ route('crm.companies.destroy', $company->id) }}" onsubmit="return confirm('Şirket kalıcı olarak silinsin mi? Bağlı kişiler silinmez.')">@csrf @method('DELETE')<button class="btn" type="submit" style="color:var(--danger);">Sil</button></form>
        @endif
    </div>
@endif
@include('crm::partials.timeline', ['relType' => 'company', 'rel' => $company])
