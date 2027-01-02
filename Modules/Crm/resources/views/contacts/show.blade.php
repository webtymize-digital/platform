@extends('crm::layout')

@section('title', $contact->fullName())

@section('crm')
    <div class="head"><h1>{{ $contact->fullName() }} @if ($contact->archived_at)<span class="cr-pill off">Arşivde</span>@endif</h1><a class="btn ghost" href="{{ route('crm.contacts.index') }}">Kişilere Dön</a></div>
    <div class="card" style="max-width: 860px;">@include('crm::contacts._details')</div>
@endsection
