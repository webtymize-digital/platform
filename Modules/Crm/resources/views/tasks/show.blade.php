@extends('crm::layout')

@section('title', $task->title)

@section('crm')
    <div class="head"><h1>{{ $task->title }}</h1><a class="btn ghost" href="{{ route('crm.tasks.index') }}">Görevlere Dön</a></div>
    <div class="card" style="max-width: 860px;">@include('crm::tasks._details')</div>
@endsection
