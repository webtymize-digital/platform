@extends('core.layout')

@section('title', 'Davet geçersiz · '.$organization->name)
@section('brand', $organization->name)

@section('content')
    <div class="card" style="max-width: 440px; margin: 40px auto;">
        <h1>Bu davet bağlantısı geçersiz</h1>
        <p style="margin-bottom: 18px;">Bağlantı daha önce kullanılmış ya da süresi dolmuş olabilir. Yeni bir davet için çalışma alanı yöneticinizle iletişime geçin.</p>
        <a href="{{ route('login') }}" style="color: var(--primary); font-weight: 600;">Giriş sayfasına git →</a>
    </div>
@endsection
