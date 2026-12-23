@extends('hrm::layout')

@section('title', 'Belge kategorileri')

@section('hrm')
    <div class="head"><h1>Belge kategorileri</h1></div>
    @include('hrm::belge.tabs')

    <div class="card">
        <h2>Kategori ekle</h2>
        <form method="POST" action="{{ route('hrm.belge.categories.store') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0;">
            @csrf
            <label>Ad<br><input type="text" name="name" required maxlength="100" style="width: 240px;"></label>
            @if ($canSensitive)
                <label style="display: flex; gap: 6px; align-items: center;"><input type="checkbox" name="is_sensitive" value="1"> Hassas (yalnızca hassas belge yetkisi olanlar görür)</label>
            @endif
            <button type="submit" class="btn accent">Ekle</button>
        </form>
    </div>

    <div class="card" style="padding: 8px 22px;">
        <table>
            <thead><tr><th>Kategori</th><th>Hassas</th><th>Durum</th><th></th></tr></thead>
            <tbody>
                @foreach ($categories as $c)
                    <tr>
                        <td>{{ $c->name }}</td>
                        <td>{{ $c->is_sensitive ? 'Evet' : 'Hayır' }}</td>
                        <td><span class="pill {{ $c->is_active ? 'active' : 'disabled' }}">{{ $c->is_active ? 'Aktif' : 'Pasif' }}</span></td>
                        <td style="white-space: nowrap;">
                            <form method="POST" action="{{ route('hrm.belge.categories.toggle', ['id' => $c->id]) }}" class="inline">@csrf @method('PUT')<button type="submit" class="btn small ghost">{{ $c->is_active ? 'Pasif yap' : 'Aktif yap' }}</button></form>
                            @if ($canDelete)
                                <form method="POST" action="{{ route('hrm.belge.categories.destroy', ['id' => $c->id]) }}" class="inline" onsubmit="return confirm('Kategori silinsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
