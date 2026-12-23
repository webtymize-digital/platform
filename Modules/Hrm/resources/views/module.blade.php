@extends('hrm::layout')

@section('title', $module['name'])

@section('hrm')
    <div class="card">
        <h1>{{ $module['name'] }}</h1>
        <p class="muted" style="margin: 8px 0 0;">{{ $module['desc'] }}</p>
        <span class="badge">Bu modül geliştiriliyor</span>
    </div>
@endsection
