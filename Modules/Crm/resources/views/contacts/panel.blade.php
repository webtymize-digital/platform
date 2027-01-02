<h2 style="margin:0 0 4px;">{{ $contact->fullName() }}</h2>
@if ($contact->archived_at)<span class="cr-pill off">Arşivde</span>@endif
<div style="margin:6px 0 16px;"><a href="{{ route('crm.contacts.show', $contact->id) }}" style="font-size:13px;">Tam sayfada aç</a></div>
@include('crm::contacts._details')
