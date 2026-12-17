@extends('core.layout')

@section('title', $organization->name)
@section('brand', $organization->name)

@section('content')
    <div class="card">
        <h1>Hoş geldiniz, {{ auth('web')->user()->name }}</h1>
        <p><strong>{{ $organization->name }}</strong> çalışma alanındasınız · Rolünüz: {{ $membership->roleLabel() }}</p>
        <span class="badge">Core 1 · giriş ve oturum çalışıyor</span>

        <form method="POST" action="{{ route('logout') }}" style="margin-top:20px;">
            @csrf
            <button type="submit" style="padding:8px 14px;border:1px solid #d6d6dc;border-radius:8px;background:#fff;cursor:pointer;">Çıkış yap</button>
        </form>
    </div>
@endsection
