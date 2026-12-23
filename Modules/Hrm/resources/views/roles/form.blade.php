@extends('hrm::layout')

@section('title', $role->exists ? 'Rolü düzenle' : 'Yeni rol')

@section('hrm')
    <div class="head"><h1>{{ $role->exists ? 'Rolü düzenle' : 'Yeni rol' }}</h1></div>

    @if ($errors->any())
        <div class="alert error">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    @php
        $selected = old('permissions', $role->permissions ?? []);
        $catalog = \Modules\Hrm\Support\Catalog::modules();
        $actions = \Modules\Hrm\Support\Catalog::ACTION_LABELS;
    @endphp

    <form method="POST" action="{{ $role->exists ? route('hrm.roles.update', ['role' => $role->id]) : route('hrm.roles.store') }}">
        @csrf
        @if ($role->exists) @method('PUT') @endif

        <div class="card">
            <label style="display: block; margin-bottom: 12px;">Rol adı<br>
                <input type="text" name="name" value="{{ old('name', $role->name) }}" required maxlength="80" style="width: 320px;" @readonly($role->isSystem())>
            </label>
            <label>Kayıt kapsamı<br>
                <select name="scope">
                    @foreach (\Modules\Hrm\Support\Catalog::SCOPE_LABELS as $value => $label)
                        <option value="{{ $value }}" @selected(old('scope', $role->scope) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <p class="muted" style="font-size: 13px; margin: 8px 0 0;">Kapsam, rolün hangi personel kayıtlarını görebileceğini belirler. Örneğin departman yöneticisi yalnızca kendi departmanındaki personeli görür.</p>
        </div>

        <div class="card">
            <h2>Modül yetkileri</h2>
            <table>
                <thead><tr><th>Modül</th>@foreach ($actions as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($catalog as $key => $module)
                        <tr>
                            <td>{{ $module['name'] }}</td>
                            @foreach ($actions as $action => $label)
                                <td>
                                    @if (in_array($action, $module['actions'], true))
                                        <input type="checkbox" name="permissions[]" value="{{ $key }}.{{ $action }}" @checked(in_array("$key.$action", $selected, true))>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="card">
            <h2>Hassas alanlar</h2>
            @foreach (\Modules\Hrm\Support\Catalog::sensitive() as $key => $label)
                <label class="hrm-check"><input type="checkbox" name="permissions[]" value="{{ $key }}" @checked(in_array($key, $selected, true))> <span>{{ $label }}</span></label>
            @endforeach
        </div>

        <div class="card">
            <h2>Yönetim</h2>
            @foreach (\Modules\Hrm\Support\Catalog::management() as $key => $label)
                <label class="hrm-check"><input type="checkbox" name="permissions[]" value="{{ $key }}" @checked(in_array($key, $selected, true))> <span>{{ $label }}</span></label>
            @endforeach
        </div>

        <button type="submit" class="btn accent">Kaydet</button>
        <a href="{{ route('hrm.roles.index') }}" class="btn ghost">Vazgeç</a>
    </form>
@endsection
