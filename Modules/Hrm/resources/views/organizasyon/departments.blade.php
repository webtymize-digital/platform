@extends('hrm::layout')

@section('title', 'Departmanlar')

@section('hrm')
    <div class="head"><h1>Organizasyon</h1></div>
    @include('hrm::organizasyon.tabs')

    @can('hrm', 'organizasyon.create')
        <div class="card">
            <h2>Departman Ekle</h2>
            <form method="POST" action="{{ route('hrm.organizasyon.store') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end;">
                @csrf
                <label>Ad<br><input type="text" name="name" value="{{ old('name') }}" required maxlength="120"></label>
                <label>Üst departman<br>
                    <select name="parent_id">
                        <option value="">— (en üst seviye)</option>
                        @foreach ($tree as $d)
                            <option value="{{ $d->id }}" @selected((string) old('parent_id') === (string) $d->id)>{{ str_repeat('— ', $d->depth) }}{{ $d->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Açıklama<br><input type="text" name="description" value="{{ old('description') }}" maxlength="500" style="width: 260px;"></label>
                <button type="submit" class="btn accent">Ekle</button>
            </form>
        </div>
    @endcan

    <div class="card" style="padding: 8px 22px;">
        @if ($tree->isEmpty())
            <p class="muted" style="margin: 14px 0;">Henüz departman yok.</p>
        @else
            <table>
                <thead><tr><th>Departman</th><th>Yönetici</th><th>Açıklama</th><th>Durum</th><th></th></tr></thead>
                <tbody>
                    @foreach ($tree as $d)
                        <tr>
                            <td style="padding-left: {{ 10 + $d->depth * 22 }}px;">@if ($d->depth)<span class="muted">└ </span>@endif<strong>{{ $d->name }}</strong></td>
                            <td class="muted">{{ $d->manager?->fullName() }}</td>
                            <td class="muted">{{ $d->description }}</td>
                            <td><span class="pill {{ $d->is_active ? 'active' : 'disabled' }}">{{ $d->is_active ? 'Aktif' : 'Pasif' }}</span></td>
                            <td style="text-align: right; white-space: nowrap;">
                                @can('hrm', 'organizasyon.update')
                                    <a href="{{ route('hrm.organizasyon.edit', ['department' => $d->id]) }}" class="btn small ghost">Düzenle</a>
                                    <form method="POST" action="{{ route('hrm.organizasyon.toggle', ['department' => $d->id]) }}" class="inline">@csrf @method('PUT')<button type="submit" class="btn small ghost">{{ $d->is_active ? 'Pasif yap' : 'Aktif yap' }}</button></form>
                                @endcan
                                @can('hrm', 'organizasyon.delete')
                                    <form method="POST" action="{{ route('hrm.organizasyon.destroy', ['department' => $d->id]) }}" class="inline" onsubmit="return confirm('Bu departman silinsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
