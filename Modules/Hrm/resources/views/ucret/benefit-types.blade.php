@extends('hrm::layout')

@section('title', 'Yan hak türleri')

@section('hrm')
    <div class="head"><h1>Yan hak türleri</h1></div>
    @include('hrm::ucret.tabs')

    <div class="card">
        <form method="POST" action="{{ route('hrm.ucret.types.store') }}" style="display: flex; gap: 10px; align-items: end; margin: 0;">
            @csrf
            <label>Ad<br><input type="text" name="name" required maxlength="100" style="width: 260px;"></label>
            <button type="submit" class="btn accent">Ekle</button>
        </form>
    </div>

    <div class="card" style="padding: 8px 22px;">
        <table>
            <thead><tr><th>Tür</th><th>Durum</th><th></th></tr></thead>
            <tbody>
                @foreach ($types as $t)
                    <tr>
                        <td>{{ $t->name }}</td>
                        <td><span class="pill {{ $t->is_active ? 'active' : 'disabled' }}">{{ $t->is_active ? 'Aktif' : 'Pasif' }}</span></td>
                        <td style="white-space: nowrap;">
                            <form method="POST" action="{{ route('hrm.ucret.types.toggle', ['id' => $t->id]) }}" class="inline">@csrf @method('PUT')<button type="submit" class="btn small ghost">{{ $t->is_active ? 'Pasif yap' : 'Aktif yap' }}</button></form>
                            @if ($canDelete)
                                <form method="POST" action="{{ route('hrm.ucret.types.destroy', ['id' => $t->id]) }}" class="inline" onsubmit="return confirm('Tür silinsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
