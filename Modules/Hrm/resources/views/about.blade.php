@extends('hrm::layout')

@section('title', 'Hakkında')

@section('hrm')
    <div class="head"><h1>Hakkında</h1></div>

    <div class="card" style="display: flex; gap: 24px; align-items: center; flex-wrap: wrap;">
        <div style="width: 84px; height: 84px; border-radius: 22px; background: #fff; border: 1px solid var(--line); display: flex; align-items: center; justify-content: center; flex: none;"><img src="{{ asset('img/webtymize-digital-w.png') }}" alt="Webtymize Digital" style="width: 64px; height: 44px; object-fit: contain;"></div>
        <div style="flex: 1 1 320px;">
            <h2 style="margin: 0 0 4px; font-size: 24px;">Webtymize HRM</h2>
            <p class="muted" style="margin: 0;">İnsan kaynakları süreçlerini tek yerden yönetmek için Webtymize Digital tarafından geliştirilen, firmaya özel ve modüler bir yönetim sistemidir.</p>
        </div>
        <div style="text-align: right;">
            <div class="muted" style="font-size: 13px;">Sürüm</div>
            <div style="font-size: 26px; font-weight: 800; color: var(--primary);">{{ $version }}</div>
        </div>
    </div>

    <div class="card">
        <h2>Ürün Bilgisi</h2>
        <table>
            <tbody>
                <tr><td class="muted" style="width: 200px;">Ürün</td><td>Webtymize HRM</td></tr>
                <tr><td class="muted">Sürüm</td><td>{{ $version }}</td></tr>
                <tr><td class="muted">Geliştirici</td><td>Webtymize Digital</td></tr>
                <tr><td class="muted">Telif</td><td>© {{ date('Y') }} Webtymize Digital. Tüm hakları saklıdır.</td></tr>
            </tbody>
        </table>
    </div>
@endsection
