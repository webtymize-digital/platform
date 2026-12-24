@extends('hrm::layout')

@section('title', 'API anahtarları')

@section('hrm')
    <div class="head"><h1>API anahtarları</h1></div>
    @include('hrm::entegrasyon.tabs')

    @if (session('new_token'))
        <div class="card" style="border: 2px solid #1a7f4b;">
            <h2 style="margin-top: 0;">Yeni API anahtarınız</h2>
            <p class="muted">Bu anahtar yalnızca şimdi gösterilir. Güvenli bir yere kaydedin; kaybederseniz yeni anahtar oluşturmanız gerekir.</p>
            <input type="text" readonly value="{{ session('new_token') }}" onclick="this.select()" style="width: 100%; font-family: monospace; padding: 10px;">
        </div>
    @endif

    <div class="card">
        <h2 style="margin-top: 0;">Yeni anahtar oluştur</h2>
        <form method="POST" action="{{ route('hrm.entegrasyon.api.store') }}">
            @csrf
            <div style="display: flex; gap: 14px; flex-wrap: wrap; align-items: end;">
                <label>Ad<br><input type="text" name="name" value="{{ old('name') }}" maxlength="120" placeholder="Örn. Muhasebe programı" required></label>
                <label>Geçerlilik<br>
                    <select name="ttl_days">
                        <option value="90">90 gün</option><option value="30">30 gün</option><option value="365">1 yıl</option><option value="0">Süresiz</option>
                    </select>
                </label>
            </div>
            <p style="margin-bottom: 4px;">Erişebileceği veriler:</p>
            <div style="display: flex; gap: 16px; flex-wrap: wrap;">
                @foreach (\Modules\Hrm\Models\HrmApiKey::SCOPES as $key => $label)
                    <label><input type="checkbox" name="scopes[]" value="{{ $key }}" @checked(is_array(old('scopes')) && in_array($key, old('scopes'), true))> {{ $label }}</label>
                @endforeach
            </div>
            <p><label><input type="checkbox" name="include_contact" value="1"> Personel yanıtlarında e-posta ve telefon da bulunsun</label></p>
            <p class="muted" style="font-size: 13px;">Anahtarlar yalnızca okuma yapar. Kimlik numarası, ücret, belge ve sağlık bilgisi API üzerinden hiçbir zaman verilmez.</p>
            <button type="submit" class="btn">Anahtar oluştur</button>
        </form>
    </div>

    <div class="card" style="padding: 8px 22px;">
        <h2 style="margin-top: 14px;">Anahtarlar</h2>
        @if ($keys->isEmpty())
            <p class="muted">Henüz anahtar yok.</p>
        @else
            <table>
                <thead><tr><th>Ad</th><th>Anahtar</th><th>Veriler</th><th>Son kullanım</th><th>İstek</th><th>Bitiş</th><th>Durum</th><th></th></tr></thead>
                <tbody>
                    @foreach ($keys as $k)
                        <tr>
                            <td>{{ $k->name }}</td>
                            <td><code>{{ $k->prefix }}…</code></td>
                            <td class="muted">{{ collect($k->scopes)->map(fn ($s) => \Modules\Hrm\Models\HrmApiKey::SCOPES[$s] ?? $s)->implode(', ') }}@if ($k->include_contact) · iletişim @endif</td>
                            <td class="muted">{{ $k->last_used_at?->format('d.m.Y H:i') ?? '—' }}</td>
                            <td class="muted">{{ $k->request_count }}</td>
                            <td class="muted">{{ $k->expires_at?->format('d.m.Y') ?? 'Süresiz' }}</td>
                            <td><span class="pill">{{ $k->statusLabel() }}</span></td>
                            <td>
                                @if ($k->revoked_at === null)
                                    <form method="POST" action="{{ route('hrm.entegrasyon.api.revoke', ['id' => $k->id]) }}" style="margin: 0;" onsubmit="return confirm('Bu anahtar iptal edilsin mi? Kullanan uygulamalar erişimini kaybeder.');">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn small danger">İptal et</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="card">
        <h2 style="margin-top: 0;">Kullanım</h2>
        <p>Adres: <code>{{ $baseUrl }}</code> — her istekte <code>Authorization: Bearer &lt;anahtar&gt;</code> başlığı gönderin. Yanıtlar JSON’dur. Dakikada en çok 120 istek yapılabilir.</p>
        <table>
            <thead><tr><th>Uç nokta</th><th>Açıklama</th></tr></thead>
            <tbody>
                <tr><td><code>GET /personel</code></td><td>Personel listesi. Süzgeçler: <code>durum</code> (aktif, ayrildi), <code>departman_id</code>, <code>guncelleme</code> (tarih), <code>sayfa</code>, <code>sayfa_boyutu</code> (en çok 100)</td></tr>
                <tr><td><code>GET /personel/{id}</code></td><td>Tek personel</td></tr>
                <tr><td><code>GET /departmanlar</code>, <code>GET /pozisyonlar</code></td><td>Organizasyon listeleri</td></tr>
                <tr><td><code>GET /izinler</code></td><td>İzin kayıtları. Süzgeçler: <code>yil</code>, <code>durum</code> (pending, approved, rejected, cancelled), <code>personel_id</code></td></tr>
                <tr><td><code>GET /devam?ay=2026-03</code></td><td>Aktif personel için aylık puantaj özeti (dakika)</td></tr>
                <tr><td><code>GET /rapor</code>, <code>GET /rapor/{kaynak}</code></td><td>Rapor kaynakları ve toplu sonuçlar: <code>olcu</code>, <code>grup</code>, <code>baslangic</code>, <code>bitis</code>, <code>departman_id</code>, <code>pozisyon_id</code></td></tr>
            </tbody>
        </table>
        <pre style="background: #f4f4f7; padding: 12px; border-radius: 8px; overflow-x: auto;">curl -H "Authorization: Bearer &lt;anahtar&gt;" "{{ $baseUrl }}/personel?durum=aktif"</pre>
    </div>
@endsection
