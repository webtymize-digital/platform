@extends('hrm::layout')

@section('title', 'İzin Türünü Düzenle')

@section('hrm')
    <div class="head"><h1>İzin Türünü Düzenle</h1></div>
    @include('hrm::izin.tabs')
    <div class="card">
        @include('hrm::izin.type-fields', ['type' => $type, 'action' => route('hrm.izin.types.update', ['id' => $type->id]), 'method' => 'PUT', 'tiers' => $tiers])
    </div>
@endsection
