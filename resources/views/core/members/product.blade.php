@extends('core.app')

@section('title', 'Kullanıcılar · '.$hostName)

@section('content')
    @php
        $initials = fn (string $n) => collect(preg_split('/\s+/u', trim($n)))->filter()->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->take(2)->implode('');
    @endphp
    <style>
        .mb-av { width: 34px; height: 34px; border-radius: 50%; background: var(--primary); color: #fff; font-weight: 700; font-size: 12px; display: inline-flex; align-items: center; justify-content: center; overflow: hidden; flex: 0 0 34px; vertical-align: middle; }
        .mb-av img { width: 100%; height: 100%; object-fit: cover; }
        .mb-name { display: inline-flex; align-items: center; gap: 10px; font-weight: 700; }
        .mb-link { background: none; border: 0; padding: 0; font: inherit; font-weight: 700; color: var(--primary); cursor: pointer; text-align: left; }
        .mb-link:hover { text-decoration: underline; }
        .mb-forms { display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 16px; align-items: start; margin-bottom: 18px; }
        .mb-forms .card { margin: 0; }
        .mb-row { display: grid; grid-template-columns: 1fr 1fr; gap: 0 14px; }
        .mb-row .full { grid-column: 1 / -1; }
        dialog.mb-dlg { border: 0; border-radius: 16px; padding: 0; width: min(560px, 94vw); box-shadow: 0 24px 70px rgba(20,20,43,.35); }
        dialog.mb-dlg::backdrop { background: rgba(20,20,43,.45); }
        .mb-dlg form { margin: 0; padding: 24px 26px 22px; }
        .mb-dlg h2 { margin: 0 0 4px; }
        .mb-meta { background: #f6f6fa; border-radius: 10px; padding: 12px 14px; font-size: 13px; color: var(--muted); line-height: 1.7; margin: 4px 0 16px; }
        .mb-meta strong { color: var(--text, #222); font-weight: 600; }
        .mb-gen { background: none; border: 0; color: var(--primary); cursor: pointer; font-size: 13px; padding: 0; margin-left: 6px; font-weight: 600; }
        .mb-ph { display: flex; align-items: center; gap: 14px; margin-bottom: 16px; }
    </style>

    <div class="head">
        <h1>Kullanıcılar</h1>
        <span class="muted">{{ $members->where('status', 'active')->count() }} aktif kullanıcı</span>
    </div>

    @if ($errors->any())
        <div class="alert error">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    @if (session('new_password'))
        @php($np = session('new_password'))
        <div class="card" style="background: #fffaf0; border: 1px solid #f1d9a8;">
            <h2>Şifre yalnızca şimdi gösteriliyor</h2>
            <p style="margin: 0 0 8px;"><strong>{{ $np['name'] }}</strong> ({{ $np['email'] }}) için şifre: <code style="font-size: 16px; background: #fff; padding: 3px 8px; border-radius: 6px; border: 1px solid var(--line);">{{ $np['password'] }}</code></p>
            <p class="muted" style="margin: 0; font-size: 13px;">Bu sayfadan ayrılınca şifre bir daha görüntülenemez. Kişiye güvenli bir yoldan iletin ve girişten sonra Profil ve Hesap sayfasından değiştirmesini söyleyin.</p>
        </div>
    @endif

    <div class="mb-forms">
        <div class="card">
            <h2>Davet Gönder</h2>
            <form method="POST" action="{{ route('members.invite') }}" style="display: flex; gap: 10px; flex-wrap: wrap; margin: 0;">
                @csrf
                <input type="email" name="email" value="{{ old('email') }}" placeholder="ornek@firma.com" required maxlength="254" style="flex: 1; min-width: 200px;">
                <select name="role" aria-label="Rol">
                    @foreach ($roleLabels as $value => $label)<option value="{{ $value }}" @selected(old('role', 'staff') === $value)>{{ $label }}</option>@endforeach
                </select>
                <button type="submit" class="btn accent">Davet Gönder</button>
            </form>
        </div>

        <div class="card">
            <h2>Kullanıcı Oluştur</h2>
            <form method="POST" action="{{ route('members.store') }}" style="margin: 0;">
                @csrf
                <div class="mb-row">
                    <label>Ad soyad<input type="text" name="name" value="{{ old('name') }}" required maxlength="120"></label>
                    <label>E-posta<input type="email" name="email" value="{{ old('email') }}" required maxlength="254"></label>
                    <label>Rol
                        <select name="role">@foreach ($roleLabels as $value => $label)<option value="{{ $value }}" @selected(old('role', 'staff') === $value)>{{ $label }}</option>@endforeach</select>
                    </label>
                    <label>Şifre <span class="muted" style="font-weight: 400;">(en az 10 karakter, boşsa otomatik)</span><input type="text" name="password" autocomplete="off" maxlength="200"></label>
                </div>
                <button type="submit" class="btn accent">Kullanıcı Oluştur</button>
            </form>
        </div>
    </div>

    <div class="card" style="padding: 8px 22px;">
        <table>
            <thead><tr><th>Ad</th><th>E-posta</th><th>Rol</th><th>Durum</th><th>Son giriş</th><th></th></tr></thead>
            <tbody>
                @foreach ($members as $m)
                    <tr>
                        <td>
                            <span class="mb-name">
                                <span class="mb-av">@if ($m->avatar_url)<img src="{{ $m->avatar_url }}" alt="">@else{{ $initials($m->user->name) }}@endif</span>
                                @if ($m->can_manage && ! $m->is_owner)
                                    <button type="button" class="mb-link" data-edit="{{ $m->id }}"
                                        data-name="{{ $m->user->name }}" data-email="{{ $m->user->email }}" data-role="{{ $m->panel_role }}"
                                        data-avatar="{{ $m->avatar_url }}"
                                        data-login="{{ $m->last_login ? $m->last_login->timezone('Europe/Istanbul')->format('d.m.Y H:i') : '' }}"
                                        data-ip="{{ $m->login_ip }}" data-device="{{ $m->login_device }}">{{ $m->user->name }}</button>
                                @else
                                    <span>{{ $m->user->name }}</span>
                                @endif
                                @if ($m->id === $me->id)<span class="muted" style="font-weight: 400;">(siz)</span>@endif
                            </span>
                        </td>
                        <td class="muted">{{ $m->user->email }}</td>
                        <td>
                            @if ($m->can_panel_role)
                                <form method="POST" action="{{ route('members.panelrole', ['membership' => $m->id]) }}" class="inline">
                                    @csrf @method('PUT')
                                    <select name="role" aria-label="Rol" @if ($m->id === $me->id) onchange="if (this.value !== 'manager' && !confirm('Kendi rolünüzü Kullanıcı yaparsanız bu panelde kullanıcı yönetemezsiniz. Devam edilsin mi?')) { this.value = 'manager'; return; } this.form.submit()" @else onchange="this.form.submit()" @endif>
                                        @foreach ($roleLabels as $value => $label)<option value="{{ $value }}" @selected($m->panel_role === $value)>{{ $label }}</option>@endforeach
                                    </select>
                                </form>
                            @else
                                <span class="pill role">{{ $roleLabels[$m->panel_role] }}</span>
                            @endif
                        </td>
                        <td><span class="pill {{ $m->isActive() ? 'active' : 'disabled' }}">{{ $m->isActive() ? 'Aktif' : 'Pasif' }}</span></td>
                        <td class="muted" style="white-space: nowrap; font-size: 13px;">{{ $m->last_login ? $m->last_login->timezone('Europe/Istanbul')->format('d.m.Y H:i') : 'Henüz girmedi' }}</td>
                        <td style="text-align: right; white-space: nowrap;">
                            @if ($m->can_toggle)
                                <form method="POST" action="{{ route('members.status', ['membership' => $m->id]) }}" class="inline"
                                      @if ($m->isActive()) onsubmit="return confirm('Bu kullanıcı pasife alınsın mı? Hesabı kapanır, giriş yapamaz; kayıtları silinmez.');" @endif>
                                    @csrf
                                    <button type="submit" class="btn small {{ $m->isActive() ? 'ghost' : 'accent' }}">{{ $m->isActive() ? 'Pasife Al' : 'Aktifleştir' }}</button>
                                </form>
                            @endif
                            @if ($m->can_delete)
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
                            <td><span class="pill role">{{ $roleLabels[($inv->product_access ?? [])[$host] ?? 'staff'] ?? 'Kullanıcı' }}</span></td>
                            <td class="muted">{{ $inv->expires_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</td>
                            <td style="text-align: right; white-space: nowrap;">
                                <form method="POST" action="{{ route('members.invitations.resend', ['invitation' => $inv->id]) }}" class="inline">@csrf<button type="submit" class="btn small ghost">Yeniden Gönder</button></form>
                                <form method="POST" action="{{ route('members.invitations.cancel', ['invitation' => $inv->id]) }}" class="inline">@csrf @method('DELETE')<button type="submit" class="btn small danger">İptal Et</button></form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- Kullanıcı penceresi: ad, e-posta, rol, şifre, profil resmi; son giriş bilgisi --}}
    <dialog class="mb-dlg" id="mbDlg">
        <form method="POST" id="mbForm" enctype="multipart/form-data" data-action="{{ route('members.update', ['membership' => 0]) }}">
            @csrf @method('PUT')
            <h2>Kullanıcıyı Düzenle</h2>
            <div class="mb-ph">
                <span class="mb-av" id="mbAv" style="width: 64px; height: 64px; flex-basis: 64px; font-size: 20px;"></span>
                <div>
                    <input type="file" name="avatar" accept="image/png,image/jpeg,image/webp" style="max-width: 100%;">
                    <label style="margin: 8px 0 0; font-weight: 400;"><input type="checkbox" name="remove_avatar" value="1"> Mevcut resmi kaldır</label>
                </div>
            </div>
            <div class="mb-row">
                <label>Ad soyad<input type="text" name="name" id="mbName" required maxlength="120"></label>
                <label>E-posta<input type="email" name="email" id="mbEmail" required maxlength="254"></label>
                <label>Rol<select name="role" id="mbRole">@foreach ($roleLabels as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label>
                <label>Yeni şifre<button type="button" class="mb-gen" id="mbGen">Üret</button><input type="text" name="password" id="mbPass" autocomplete="off" maxlength="200" placeholder="Boş bırakırsanız değişmez"></label>
            </div>
            <div class="mb-meta" id="mbMeta"></div>
            <div style="display: flex; gap: 10px; justify-content: flex-end;">
                <button type="button" class="btn ghost" id="mbCancel">Vazgeç</button>
                <button type="submit" class="btn accent">Kaydet</button>
            </div>
        </form>
    </dialog>

    <script>
    (function () {
        var dlg = document.getElementById('mbDlg'), form = document.getElementById('mbForm');
        if (!dlg || !dlg.showModal) return;
        var ini = function (n) { return n.trim().split(/\s+/).slice(0, 2).map(function (w) { return w.charAt(0).toLocaleUpperCase('tr'); }).join(''); };
        document.querySelectorAll('[data-edit]').forEach(function (b) {
            b.addEventListener('click', function () {
                var d = b.dataset;
                form.action = form.dataset.action.replace(/0$/, d.edit);
                document.getElementById('mbName').value = d.name;
                document.getElementById('mbEmail').value = d.email;
                document.getElementById('mbRole').value = d.role;
                document.getElementById('mbPass').value = '';
                form.querySelector('[name=avatar]').value = '';
                form.querySelector('[name=remove_avatar]').checked = false;
                var av = document.getElementById('mbAv'); av.textContent = '';
                if (d.avatar) { var im = document.createElement('img'); im.src = d.avatar; im.alt = ''; av.appendChild(im); } else { av.textContent = ini(d.name); }
                var meta = document.getElementById('mbMeta'); meta.textContent = '';
                [['Son giriş', d.login || 'Henüz girmedi'], ['IP adresi', d.ip || '—'], ['Cihaz', d.device || '—']].forEach(function (r) {
                    var line = document.createElement('div'), k = document.createElement('strong');
                    k.textContent = r[0] + ': '; line.appendChild(k); line.appendChild(document.createTextNode(r[1])); meta.appendChild(line);
                });
                dlg.showModal();
            });
        });
        document.getElementById('mbCancel').addEventListener('click', function () { dlg.close(); });
        dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });
        document.getElementById('mbGen').addEventListener('click', function () {
            var chars = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789', out = '', a = new Uint32Array(14);
            (window.crypto || window.msCrypto).getRandomValues(a);
            for (var i = 0; i < a.length; i++) out += chars.charAt(a[i] % chars.length);
            document.getElementById('mbPass').value = out;
        });
    })();
    </script>
@endsection
