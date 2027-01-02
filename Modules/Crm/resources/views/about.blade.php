@extends('crm::layout')

@section('title', 'Hakkında')

@section('crm')
    <div class="head"><h1>Hakkında</h1></div>
    <div class="card" style="display: flex; gap: 24px; align-items: center; flex-wrap: wrap;">
        <div style="flex: 1 1 320px;">
            <h2 style="margin: 0 0 4px; font-size: 24px;">Webtymize CRM</h2>
            <p class="muted" style="margin: 0;">Şirketlerinizi, kişilerinizi ve müşteri ilişkilerinizi tek yerden yönetmeniz için Webtymize Digital tarafından geliştirilen sade ve hızlı bir CRM uygulamasıdır.</p>
        </div>
        <div style="text-align: right;"><div class="muted" style="font-size: 13px;">Sürüm</div><div style="font-size: 26px; font-weight: 800; color: var(--primary);">{{ $version }}</div></div>
    </div>
    <div class="card">
        <h2>Ürün Bilgisi</h2>
        <table><tbody>
            <tr><td class="muted" style="width: 200px;">Ürün</td><td>Webtymize CRM</td></tr>
            <tr><td class="muted">Sürüm</td><td>{{ $version }}</td></tr>
            <tr><td class="muted">Geliştirici</td><td>Webtymize Digital</td></tr>
            <tr><td class="muted">Telif</td><td>© {{ date('Y') }} Webtymize Digital. Tüm hakları saklıdır.</td></tr>
        </tbody></table>
    </div>
@endsection
