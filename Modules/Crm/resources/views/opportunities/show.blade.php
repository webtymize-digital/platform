@extends('crm::layout')

@section('title', $opp->name)

@section('crm')
    <div class="head"><h1>{{ $opp->name }} @if ($opp->archived_at)<span class="cr-pill off">Arşivde</span>@endif</h1><a class="btn ghost" href="{{ route('crm.opportunities.index') }}">Fırsatlara Dön</a></div>
    <div class="card" style="max-width: 860px;">@include('crm::opportunities._details')</div>
@endsection
