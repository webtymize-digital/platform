@extends('core.app')

@section('title', $product->name)

@section('content')
    <div class="card">
        <h1>{{ $product->name }}</h1>
        <p class="muted" style="margin: 8px 0 0;">Ürün rolünüz: <strong>{{ \App\Core\Permissions\Models\ProductAccess::ROLE_LABELS[$role] ?? $role }}</strong></p>
        <span class="badge">Bu modül geliştiriliyor</span>
    </div>
@endsection
