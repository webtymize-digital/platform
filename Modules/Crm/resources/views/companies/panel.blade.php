<h2 style="margin:0 0 4px;">{{ $company->name }}</h2>
@if ($company->archived_at)<span class="cr-pill off">Arşivde</span>@endif
<div style="margin:6px 0 16px;"><a href="{{ route('crm.companies.show', $company->id) }}" style="font-size:13px;">Tam sayfada aç</a></div>
@include('crm::companies._details')
