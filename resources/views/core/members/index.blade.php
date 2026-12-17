@extends('core.app')

@section('title', 'Kullanıcılar · '.$organization->name)

@section('content')
    <div class="head">
        <h1>Kullanıcılar</h1>
        <span class="muted">{{ $members->where('status', 'active')->count() }} aktif üye · kapasite {{ $organization->user_capacity }}</span>
    </div>

    @if ($errors->any())
        <div class="alert error">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="card">
        <h2>Davet gönder</h2>
        <form method="POST" action="{{ route('members.invite') }}" style="display: flex; gap: 10px; flex-wrap: wrap;">
            @csrf
            <input type="email" name="email" value="{{ old('email') }}" placeholder="ornek@firma.com" required maxlength="254" style="flex: 1; min-width: 240px;">
            <select name="role">
                @foreach ($roleOptions as $value => $label)
                    <option value="{{ $value }}" @selected(old('role', 'member') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn accent">Davet gönder</button>
        </form>
        <p class="muted" style="margin: 10px 0 0; font-size: 13px;">Davet bağlantısı 7 gün geçerlidir. Yönetici kullanıcı davet edip rolleri yönetebilir; Sahip ayrıca firma, abonelik ve ödeme işlemlerini yapar.</p>
    </div>

    <div class="card" style="padding: 8px 22px;">
        <table>
            <thead><tr><th>Ad</th><th>E-posta</th><th>Rol</th><th>Durum</th><th></th></tr></thead>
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
                        <td><span class="pill {{ $m->isActive() ? 'active' : 'disabled' }}">{{ $m->isActive() ? 'Aktif' : 'Kapalı' }}</span></td>
                        <td style="text-align: right;">
                            @if ($m->can_toggle)
                                <form method="POST" action="{{ route('members.status', ['membership' => $m->id]) }}" class="inline"
                                      @if ($m->isActive()) onsubmit="return confirm('Bu kullanıcı kapatılsın mı? Çalışma alanına giremeyecek.');" @endif>
                                    @csrf
                                    <button type="submit" class="btn small {{ $m->isActive() ? 'danger' : 'ghost' }}">{{ $m->isActive() ? 'Kapat' : 'Yeniden aç' }}</button>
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
            <h2>Bekleyen davetler</h2>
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
                                        <button type="submit" class="btn small ghost">Yeniden gönder</button>
                                    </form>
                                    <form method="POST" action="{{ route('members.invitations.cancel', ['invitation' => $inv->id]) }}" class="inline">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn small danger">İptal et</button>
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
