@extends('crm::layout')

@section('title', $company->name)

@section('crm')
    <div class="head"><h1>{{ $company->name }} @if ($company->archived_at)<span class="cr-pill off">Arşivde</span>@endif</h1><a class="btn ghost" href="{{ route('crm.companies.index') }}">Şirketlere Dön</a></div>
    <div class="card" style="max-width: 860px;">@include('crm::companies._details')</div>
@endsection
