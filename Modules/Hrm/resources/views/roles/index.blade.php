@extends('hrm::layout')

@section('title', 'İK Rolleri ve Yetkiler')

@section('hrm')
    <div class="head">
        <h1>Roller ve Yetkiler</h1>
        <a href="{{ route('hrm.roles.create') }}" class="btn accent">Yeni Rol</a>
    </div>

    @if ($errors->any())
        <div class="alert error">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="card" style="padding: 8px 22px;">
        <table>
            <thead><tr><th>Rol</th><th>Kapsam</th><th>Yetki</th><th>Kullanıcı</th><th></th></tr></thead>
            <tbody>
                @foreach ($roles as $role)
                    <tr>
                        <td><strong>{{ $role->name }}</strong> @if ($role->isSystem())<span class="pill role">Hazır</span>@endif</td>
                        <td class="muted">{{ \Modules\Hrm\Support\Catalog::SCOPE_LABELS[$role->scope] ?? $role->scope }}</td>
                        <td class="muted">{{ $role->isLocked() ? 'Tümü' : count($role->permissions ?? []) }}</td>
                        <td class="muted">{{ $role->assignments_count }}</td>
                        <td style="text-align: right; white-space: nowrap;">
                            @unless ($role->isLocked())
                                <a href="{{ route('hrm.roles.edit', ['role' => $role->id]) }}" class="btn small ghost">Düzenle</a>
                            @endunless
                            @unless ($role->isSystem())
                                <form method="POST" action="{{ route('hrm.roles.destroy', ['role' => $role->id]) }}" class="inline" onsubmit="return confirm('Bu rol silinsin mi?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn small danger">Sil</button>
                                </form>
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="muted" style="font-size: 13px; margin: 10px 0 4px;">Firma Sahibi ve Yöneticisi her zaman tüm yetkilere sahiptir. Rol atanmamış kullanıcılar ürün rollerine göre varsayılan yetki alır (Yönetici → İK yöneticisi, diğerleri → Personel).</p>
    </div>

    <div class="card">
        <h2>Kullanıcı Rolleri</h2>
        <p class="muted" style="margin: 0 0 12px; font-size: 14px;">Yalnızca İK ürününe erişimi olan kullanıcılar listelenir. Bir kullanıcıya birden fazla rol verilebilir; yetkiler birleşir.</p>
        <table>
            <thead><tr><th>Kullanıcı</th><th>Roller</th><th></th></tr></thead>
            <tbody>
                @foreach ($members as $m)
                    @php $implicit = in_array($m->role, ['owner', 'admin'], true); $mine = $assigned->get($m->id, []); @endphp
                    <tr>
                        <td><strong>{{ $m->user->name }}</strong><br><span class="muted" style="font-size: 13px;">{{ $m->user->email }}</span></td>
                        @if ($implicit)
                            <td colspan="2" class="muted">{{ $m->roleLabel() }}: her zaman tüm yetkilere sahip</td>
                        @elseif ($m->id === $me->id && ! $isAdmin)
                            <td colspan="2" class="muted">Kendi rollerinizi değiştiremezsiniz</td>
                        @else
                            <td colspan="2">
                                <form method="POST" action="{{ route('hrm.roles.assign', ['membership' => $m->id]) }}" style="display: flex; gap: 14px; flex-wrap: wrap; align-items: center; margin: 0;">
                                    @csrf @method('PUT')
                                    @foreach ($roles as $role)
                                        <label style="font-size: 14px; display: inline-flex; gap: 5px; align-items: center;">
                                            <input type="checkbox" name="roles[]" value="{{ $role->id }}" @checked(in_array($role->id, $mine, true))> {{ $role->name }}
                                        </label>
                                    @endforeach
                                    <button type="submit" class="btn small">Kaydet</button>
                                </form>
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
