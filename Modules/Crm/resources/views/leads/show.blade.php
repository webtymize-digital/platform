@extends('crm::layout')

@section('title', $lead->fullName())

@section('crm')
    <div class="head"><h1>{{ $lead->fullName() }} @if ($lead->archived_at)<span class="cr-pill off">Arşivde</span>@endif</h1><a class="btn ghost" href="{{ route('crm.leads.index') }}">Potansiyellere Dön</a></div>
    <div class="card" style="max-width: 860px;">@include('crm::leads._details')</div>
@endsection
