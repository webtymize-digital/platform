<h2 style="margin:0 0 4px;">{{ $opp->name }}</h2>
@if ($opp->archived_at)<span class="cr-pill off">Arşivde</span>@endif
<div style="margin:6px 0 16px;"><a href="{{ route('crm.opportunities.show', $opp->id) }}" style="font-size:13px;">Tam sayfada aç</a></div>
@include('crm::opportunities._details')
