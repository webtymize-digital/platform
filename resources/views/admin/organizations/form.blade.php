@extends('admin.layout')

@php($editing = $organization->exists)

@section('title', $editing ? $organization->name : 'Yeni firma')

@section('content')
    <div class="head">
        <div>
            <a href="{{ route('panel.organizations.index') }}" class="muted" style="text-decoration: none;">← Firmalar</a>
            <h1 style="margin-top: 6px;">{{ $editing ? $organization->name : 'Yeni firma' }}</h1>
        </div>
        @if ($editing)
            <div style="display: flex; gap: 10px;">
                <a href="{{ route('panel.subscriptions.edit', $organization) }}" class="btn">Abonelik ve ürünler</a>
                @if ($organization->isActive())
                    <a href="{{ $organization->url('/giris') }}" target="_blank" rel="noopener" class="btn ghost">Çalışma alanını aç ↗</a>
                @endif
            </div>
        @endif
    </div>

    <div class="card">
        <h2>Firma bilgileri</h2>
        <form method="POST" action="{{ $editing ? route('panel.organizations.update', $organization) : route('panel.organizations.store') }}">
            @csrf
            @if ($editing) @method('PUT') @endif

            <div class="row">
                <div class="field">
                    <label for="name">Firma adı</label>
                    <input id="name" name="name" type="text" value="{{ old('name', $organization->name) }}" required maxlength="120">
                    @error('name') <div class="err">{{ $message }}</div> @enderror
                </div>
                <div class="field">
                    <label for="subdomain">Alt alan adı</label>
                    <div class="suffix">
                        <input id="subdomain" name="subdomain" type="text" value="{{ old('subdomain', $organization->subdomain) }}" required maxlength="30" autocomplete="off">
                        <span>.{{ config('platform.domain') }}</span>
                    </div>
                    @error('subdomain') <div class="err">{{ $message }}</div> @enderror
                    @if ($editing)
                        <div class="hint">Değiştirilirse firmanın eski adresi çalışmaz ve kullanıcıların yeniden giriş yapması gerekir.</div>
                    @else
                        <div class="hint">3-30 karakter; küçük harf, rakam ve tire.</div>
                    @endif
                </div>
            </div>

            @unless ($editing)
                <div class="field">
                    <label for="owner_email">Sahip e-postası</label>
                    <input id="owner_email" name="owner_email" type="email" value="{{ old('owner_email') }}" required maxlength="254">
                    @error('owner_email') <div class="err">{{ $message }}</div> @enderror
                    <div class="hint">Firma oluşturulunca bu adrese, şifresini belirleyip giriş yapabileceği bir davet bağlantısı gönderilir (7 gün geçerli).</div>
                </div>
            @endunless

            <div class="row">
                <div class="field">
                    <label for="user_capacity">Kullanıcı kapasitesi</label>
                    <input id="user_capacity" name="user_capacity" type="number" min="1" max="10000" value="{{ old('user_capacity', $organization->user_capacity) }}" required>
                    @error('user_capacity') <div class="err">{{ $message }}</div> @enderror
                </div>
                <div class="field">
                    <label for="status">Durum</label>
                    <select id="status" name="status">
                        <option value="active" @selected(old('status', $organization->status) === 'active')>Aktif</option>
                        <option value="suspended" @selected(old('status', $organization->status) === 'suspended')>Askıda (kimse giriş yapamaz)</option>
                    </select>
                    @error('status') <div class="err">{{ $message }}</div> @enderror
                </div>
            </div>

            <button type="submit" class="btn">{{ $editing ? 'Kaydet' : 'Firmayı oluştur' }}</button>
        </form>
    </div>

    @if ($editing)
        <div class="card">
            <h2>Davetler</h2>
            @if ($invitations->isNotEmpty())
                <table style="margin-bottom: 18px;">
                    <thead><tr><th>E-posta</th><th>Rol</th><th>Durum</th><th>Geçerlilik</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($invitations as $inv)
                            <tr>
                                <td>{{ $inv->email }}</td>
                                <td>{{ $inv->roleLabel() }}</td>
                                <td><span class="pill {{ $inv->isPending() ? 'active' : ($inv->isAccepted() ? '' : 'suspended') }}">{{ $inv->statusLabel() }}</span></td>
                                <td class="muted">{{ $inv->isAccepted() ? $inv->accepted_at->format('d.m.Y') : $inv->expires_at?->format('d.m.Y H:i') }}</td>
                                <td style="text-align: right;">
                                    @unless ($inv->isAccepted())
                                        <form method="POST" action="{{ route('panel.invitations.resend', [$organization, $inv->id]) }}">
                                            @csrf
                                            <button type="submit" class="btn ghost" style="padding: 6px 12px;">Yeniden gönder</button>
                                        </form>
                                    @endunless
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            <form method="POST" action="{{ route('panel.invitations.store', $organization) }}" style="display: flex; gap: 10px; align-items: flex-start;">
                @csrf
                <div style="flex: 1;">
                    <input name="email" type="email" placeholder="sahip@firma.com" value="{{ old('email') }}" required maxlength="254">
                    @error('email') <div class="err">{{ $message }}</div> @enderror
                </div>
                <button type="submit" class="btn">Sahip daveti gönder</button>
            </form>
        </div>

        <div class="card">
            <h2>Üyeler</h2>
            @error('reset') <div class="err" style="margin-bottom: 12px;">{{ $message }}</div> @enderror
            <p class="hint" style="margin-top: 0;">Şifreler şifrelenerek saklanır, görüntülenemez. Kullanıcı şifresini unuttuysa ona sıfırlama bağlantısı gönderebilirsiniz.</p>
            @if ($members->isEmpty())
                <p class="muted">Bu firmada henüz üye yok. Sahip daveti kabul edildiğinde burada görünür.</p>
            @else
                <table>
                    <thead><tr><th>Ad</th><th>E-posta</th><th>Rol</th><th>Durum</th><th>Katılma</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($members as $m)
                            <tr>
                                <td>{{ $m->user->name }}</td>
                                <td class="muted">{{ $m->user->email }}</td>
                                <td>{{ $m->roleLabel() }}</td>
                                <td><span class="pill {{ $m->isActive() ? 'active' : 'suspended' }}">{{ $m->isActive() ? 'Aktif' : 'Kapalı' }}</span></td>
                                <td class="muted">{{ $m->created_at?->format('d.m.Y') }}</td>
                                <td style="text-align: right;">
                                    @if ($m->isActive())
                                        <form method="POST" action="{{ route('panel.members.password-reset', [$organization, $m->id]) }}" onsubmit="return confirm('{{ $m->user->email }} adresine şifre sıfırlama bağlantısı gönderilsin mi?');">
                                            @csrf
                                            <button type="submit" class="btn ghost" style="padding: 6px 12px;">Şifre sıfırlama gönder</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <div class="card" style="border: 1px solid #f0c4bf;">
            <h2 style="color: var(--danger);">Firmayı sil</h2>
            <p class="muted" style="margin-top: 0;">Firma, üyelikleri, davetleri, aboneliği, dosyaları ve firmanın işlem kayıtları kalıcı olarak silinir; başka firmada üyeliği olmayan kullanıcı hesapları da kaldırılır. <strong>Geri alınamaz.</strong> Geçici olarak kapatmak için durumu "Askıda" yapın.</p>
            <form method="POST" action="{{ route('panel.organizations.destroy', $organization) }}" onsubmit="return confirm('{{ $organization->name }} firması kalıcı olarak silinecek. Emin misiniz?');" style="display: flex; gap: 10px; align-items: flex-start;">
                @csrf @method('DELETE')
                <div style="flex: 1;">
                    <input name="confirm" type="text" placeholder="Onay için «{{ $organization->subdomain }}» yazın" autocomplete="off" required>
                    @error('confirm') <div class="err">{{ $message }}</div> @enderror
                </div>
                <button type="submit" class="btn" style="background: var(--danger);">Firmayı sil</button>
            </form>
        </div>
    @endif
@endsection
