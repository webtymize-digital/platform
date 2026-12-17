@extends('core.app')

@section('title', $organization->name)

@section('content')
    <div class="card">
        <h1>Hoş geldiniz, {{ auth('web')->user()->name }}</h1>
        <p class="muted" style="margin: 8px 0 0;"><strong>{{ $organization->name }}</strong> çalışma alanındasınız · Rolünüz: {{ $membership->roleLabel() }}</p>
        <span class="badge">Ürünler (Proje Yönetimi, CRM, İK) Core tamamlanınca burada görünecek</span>
    </div>
@endsection
