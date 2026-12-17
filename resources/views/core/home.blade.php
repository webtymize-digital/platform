@extends('core.layout')

@section('title', $organization->name)
@section('brand', $organization->name)

@section('content')
    <div class="card">
        <h1>Hoş geldiniz</h1>
        <p><strong>{{ $organization->name }}</strong> çalışma alanındasınız ({{ $organization->subdomain }}).</p>
        <span class="badge">Core 1 · firma çözümleme çalışıyor</span>
    </div>
@endsection
