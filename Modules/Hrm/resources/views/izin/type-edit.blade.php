@extends('hrm::layout')

@section('title', 'İzin türünü düzenle')

@section('hrm')
    <div class="head"><h1>İzin türünü düzenle</h1></div>
    @include('hrm::izin.tabs')
    <div class="card">
        @include('hrm::izin.type-fields', ['type' => $type, 'action' => route('hrm.izin.types.update', ['id' => $type->id]), 'method' => 'PUT', 'tiers' => $tiers])
    </div>
@endsection
