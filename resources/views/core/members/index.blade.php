@extends('core.app')

@section('title', 'Kullanıcılar · '.$organization->name)

@section('content')
    <div class="head">
        <h1>Kullanıcılar</h1>
        @if ($hasSeatLimit)
            <span class="muted">{{ $members->where('status', 'active')->count() }} aktif üye · Kapasite: <strong style="color: {{ $usedSeats >= $organization->user_capacity ? 'var(--danger)' : 'var(--primary)' }};">{{ $usedSeats }} / {{ $organization->user_capacity }}</strong> kullanıcı</span>
        @else
            <span class="muted">{{ $members->where('status', 'active')->count() }} aktif üye</span>
        @endif
    </div>

    @if ($errors->any())
        <div class="alert error">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    @if (session('new_password'))
        @php($np = session('new_password'))
        <div class="card" style="background: #fffaf0; border: 1px solid #f1d9a8;">
            <h2>Şifre yalnızca şimdi gösteriliyor</h2>
            <p style="margin: 0 0 8px;"><strong>{{ $np['name'] }}</strong> ({{ $np['email'] }}) için şifre: <code style="font-size: 16px; background: #fff; padding: 3px 8px; border-radius: 6px; border: 1px solid var(--line);">{{ $np['password'] }}</code></p>
            <p class="muted" style="margin: 0; font-size: 13px;">Bu sayfadan ayrılınca şifre bir daha görüntülenemez; sistem şifreleri okunabilir biçimde saklamaz. Kişiye güvenli bir yoldan iletin ve girişten sonra Profil ve Hesap sayfasından değiştirmesini söyleyin.</p>
        </div>
    @endif

    <div class="card">
        <h2>Davet Gönder</h2>
        <form method="POST" action="{{ route('members.invite') }}" style="display: flex; gap: 10px; flex-wrap: wrap;">
            @csrf
            <input type="email" name="email" value="{{ old('email') }}" placeholder="ornek@firma.com" required maxlength="254" style="flex: 1; min-width: 240px;">
            <select name="role">
                @foreach ($roleOptions as $value => $label)
                    <option value="{{ $value }}" @selected(old('role', 'member') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn accent">Davet Gönder</button>
        </form>
        @if ($hrmHost)
            <p class="muted" style="margin: 10px 0 0; font-size: 13px;">Kişiye Webtymize HRM'e katılım daveti gönderilir. Davet kabul edildikten sonra aşağıdaki listeden yetkisini seçin. Davet bağlantısı 7 gün geçerlidir.</p>
        @else
            <p class="muted" style="margin: 10px 0 0; font-size: 13px;">Davet kabul edildikten sonra kişiye aşağıdaki listeden ürün erişimi verilir; kapasiteden yalnızca en az bir ürüne erişimi olan kullanıcılar düşer. Davet bağlantısı 7 gün geçerlidir. Yönetici kullanıcı davet edip rolleri yönetebilir; Sahip ayrıca firma, abonelik ve ödeme işlemlerini yapar.</p>
        @endif
    </div>

    @if ($hrmHost)
        <div class="card">
            <h2>Kullanıcı Ekle</h2>
            <p class="muted" style="margin: 0 0 14px; font-size: 13px;">Davet göndermeden hesabı kendiniz oluşturun. Şifreyi siz yazabilir ya da boş bırakıp sistemin üretmesini isteyebilirsiniz; oluşturulduktan sonra şifre bir kez gösterilir.</p>
            <form method="POST" action="{{ route('members.store') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end;">
                @csrf
                <label>Ad soyad<br><input type="text" name="name" value="{{ old('name') }}" required maxlength="120" style="width: 200px;"></label>
                <label>E-posta<br><input type="email" name="email" value="{{ old('email') }}" required maxlength="254" style="width: 240px;"></label>
                <label>Rol<br>
                    <select name="role">
                        @foreach ($roleOptions as $value => $label)
                            <option value="{{ $value }}" @selected(old('role', 'member') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Yetki<br>
                    <select name="access">
                        <option value="">Erişim yok</option>
                        @foreach (\App\Core\Permissions\Models\ProductAccess::HRM_LABELS as $value => $label)
                            <option value="{{ $value }}" @selected(old('access', 'staff') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Şifre (isteğe bağlı, en az 10 karakter)<br><input type="text" name="password" autocomplete="off" maxlength="200" style="width: 230px;" placeholder="Boşsa otomatik üretilir"></label>
                <button type="submit" class="btn accent">Kullanıcı Oluştur</button>
            </form>
        </div>
    @endif

    <div class="card" style="padding: 8px 22px;">
        <table>
            <thead><tr><th>Ad</th><th>E-posta</th><th>Rol</th><th>{{ $hrmHost ? 'Yetki' : 'Ürün erişimi' }}</th><th>Durum</th>@if ($hrmHost)<th>Son giriş</th>@endif<th>{{ $hrmHost ? 'İşlemler' : '' }}</th></tr></thead>
            <tbody>
                @foreach ($members as $m)
                    <tr>
                        <td><strong>{{ $m->user->name }}</strong> @if ($m->id === $me->id)<span class="muted">(siz)</span>@endif</td>
                        <td class="muted">{{ $m->user->email }}</td>
                        <td>
                            @if ($m->can_manage)
                                <form method="POST" action="{{ route('members.role', ['membership' => $m->id]) }}" class="inline">
                                    @csrf @method('PUT')
                                    <select name="role" onchange="this.form.submit()">
                                        @foreach (\App\Core\Memberships\Models\Membership::ROLE_LABELS as $value => $label)
                                            @if ($value !== 'owner' || $me->role === 'owner' || $m->role === 'owner')
                                                <option value="{{ $value }}" @selected($m->role === $value)>{{ $label }}</option>
                                            @endif
                                        @endforeach
                                    </select>
                                    <noscript><button type="submit" class="btn small ghost">Kaydet</button></noscript>
                                </form>
                            @else
                                <span class="pill role">{{ $m->roleLabel() }}</span>
                            @endif
                        </td>
                        <td>
                            @if ($hrmHost)
                                @php($hrmRole = \App\Core\Permissions\Models\ProductAccess::hrmRole($m->access['hrm'] ?? null))
                                @if ($products->where('key', 'hrm')->isEmpty())
                                    <span class="muted">—</span>
                                @elseif ($m->can_products)
                                    <form method="POST" action="{{ route('members.products', ['membership' => $m->id]) }}" class="inline">
                                        @csrf @method('PUT')
                                        <input type="hidden" name="only" value="hrm">
                                        <select name="access[hrm]" onchange="this.form.submit()">
                                            <option value="">Erişim yok</option>
                                            @foreach (\App\Core\Permissions\Models\ProductAccess::HRM_LABELS as $value => $label)
                                                <option value="{{ $value }}" @selected($hrmRole === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <noscript><button type="submit" class="btn small ghost">Kaydet</button></noscript>
                                    </form>
                                @else
                                    <span class="pill role">{{ \App\Core\Permissions\Models\ProductAccess::HRM_LABELS[$hrmRole] ?? 'Erişim yok' }}</span>
                                @endif
                            @elseif ($products->isEmpty())
                                <span class="muted">—</span>
                            @elseif ($m->can_products)
                                <form method="POST" action="{{ route('members.products', ['membership' => $m->id]) }}" style="display: flex; flex-direction: column; gap: 4px; margin: 0;">
                                    @csrf @method('PUT')
                                    @foreach ($products as $product)
                                        <label style="display: flex; align-items: center; gap: 6px; font-size: 13px;">
                                            <span style="min-width: 110px;">{{ $product->name }}</span>
                                            <select name="access[{{ $product->key }}]" onchange="this.form.submit()" style="padding: 4px 8px; font-size: 13px;">
                                                <option value="">Erişim yok</option>
                                                @foreach (\App\Core\Permissions\Models\ProductAccess::ROLE_LABELS as $value => $label)
                                                    <option value="{{ $value }}" @selected(($m->access[$product->key] ?? null) === $value)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                    @endforeach
                                    <noscript><button type="submit" class="btn small ghost">Kaydet</button></noscript>
                                </form>
                            @else
                                @forelse ($m->access as $key => $role)
                                    <div style="font-size: 13px;">{{ $products->firstWhere('key', $key)?->name }}: {{ \App\Core\Permissions\Models\ProductAccess::ROLE_LABELS[$role] ?? $role }}</div>
                                @empty
                                    <span class="muted" style="font-size: 13px;">Erişim yok</span>
                                @endforelse
                            @endif
                        </td>
                        <td><span class="pill {{ $m->isActive() ? 'active' : 'disabled' }}">{{ $m->isActive() ? 'Aktif' : 'Kapalı' }}</span></td>
                        @if ($hrmHost)
                            <td class="muted" style="white-space: nowrap; font-size: 13px;">{{ $m->last_login ? $m->last_login->timezone('Europe/Istanbul')->format('d.m.Y H:i') : 'Henüz girmedi' }}</td>
                        @endif
                        <td style="text-align: right; white-space: nowrap;">
                            @if ($hrmHost && $m->can_manage)
                                <details style="display: inline-block; position: relative; text-align: left;">
                                    <summary class="btn small ghost" style="list-style: none; display: inline-block;">Şifre</summary>
                                    <form method="POST" action="{{ route('members.password', ['membership' => $m->id]) }}" style="position: absolute; right: 0; z-index: 5; width: 280px; margin-top: 6px; padding: 14px; background: #fff; border: 1px solid var(--line); border-radius: 12px; box-shadow: 0 12px 32px rgba(20,20,43,.14);">
                                        @csrf @method('PUT')
                                        <label>Yeni şifre<br><input type="text" name="password" autocomplete="off" maxlength="200" placeholder="Boşsa otomatik üretilir"></label>
                                        <p class="muted" style="font-size: 12px; margin: 0 0 10px;">En az 10 karakter. Kaydedince şifre bir kez gösterilir.</p>
                                        <button type="submit" class="btn small">Şifre Belirle</button>
                                    </form>
                                </details>
                            @endif
                            @if ($m->can_toggle)
                                <form method="POST" action="{{ route('members.status', ['membership' => $m->id]) }}" class="inline"
                                      @if ($m->isActive()) onsubmit="return confirm('Bu kullanıcı kapatılsın mı? Çalışma alanına giremeyecek.');" @endif>
                                    @csrf
                                    <button type="submit" class="btn small {{ $m->isActive() ? 'danger' : 'ghost' }}">{{ $m->isActive() ? 'Kapat' : 'Yeniden aç' }}</button>
                                </form>
                            @endif
                            @if ($hrmHost && $m->can_delete)
                                <form method="POST" action="{{ route('members.destroy', ['membership' => $m->id]) }}" class="inline"
                                      onsubmit="return confirm('Bu kullanıcı silinsin mi? Hesabı ve yetkileri kaldırılır; personel kaydı silinmez. Bu işlem geri alınamaz.');">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn small danger">Sil</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if ($pending->isNotEmpty())
        <div class="card" style="padding: 18px 22px 8px;">
            <h2>Bekleyen Davetler</h2>
            <table>
                <thead><tr><th>E-posta</th><th>Rol</th><th>Son geçerlilik</th><th></th></tr></thead>
                <tbody>
                    @foreach ($pending as $inv)
                        <tr>
                            <td>{{ $inv->email }}</td>
                            <td><span class="pill role">{{ $inv->roleLabel() }}</span></td>
                            <td class="muted">{{ $inv->expires_at->format('d.m.Y H:i') }}</td>
                            <td style="text-align: right; white-space: nowrap;">
                                @if ($inv->role !== 'owner' || $me->role === 'owner')
                                    <form method="POST" action="{{ route('members.invitations.resend', ['invitation' => $inv->id]) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="btn small ghost">Yeniden Gönder</button>
                                    </form>
                                    <form method="POST" action="{{ route('members.invitations.cancel', ['invitation' => $inv->id]) }}" class="inline">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn small danger">İptal Et</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
