@extends('core.app')

@section('title', $organization->name)

@section('content')
    <div class="card">
        <h1>Hoş geldiniz, {{ auth('web')->user()->name }}</h1>
        <p class="muted" style="margin: 8px 0 0;"><strong>{{ $organization->name }}</strong> çalışma alanındasınız · Rolünüz: {{ $membership->panelRoleLabel() }}</p>
    </div>

    <h2 style="margin: 26px 0 12px;">Ürünler</h2>
    @if ($products->isEmpty())
        <div class="card"><p class="muted" style="margin: 0;">Çalışma alanınızda henüz aktif bir ürün yok.</p></div>
    @else
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 16px;">
            @foreach ($products as $product)
                @php($role = $access[$product->key] ?? null)
                <div class="card" style="margin: 0; border-top: 4px solid {{ $role ? 'var(--accent)' : 'var(--line)' }};">
                    <h2 style="margin-bottom: 6px;">{{ $product->name }}</h2>
                    @if ($role)
                        <p class="muted" style="margin: 0 0 14px; font-size: 14px;">Rolünüz: {{ request()->attributes->get('product_host') ? (\App\Core\Permissions\Models\ProductAccess::HRM_LABELS[\App\Core\Permissions\Models\ProductAccess::hrmRole($role)] ?? 'Kullanıcı') : (\App\Core\Permissions\Models\ProductAccess::ROLE_LABELS[$role] ?? $role) }}</p>
                        @if (\Illuminate\Support\Facades\Route::has($product->key.'.home'))
                            <a href="{{ route($product->key.'.home') }}" class="btn small accent">Aç →</a>
                        @else
                            <span class="muted" style="font-size: 14px;">Yakında</span>
                        @endif
                    @else
                        <p class="muted" style="margin: 0; font-size: 14px;">Bu ürüne erişiminiz yok. Çalışma alanı yöneticinizden erişim isteyebilirsiniz.</p>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
@endsection
