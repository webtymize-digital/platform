@extends('hrm::layout')

@section('title', $def['title'])

@section('hrm')
    <div class="head"><h1>Organizasyon</h1></div>
    @include('hrm::organizasyon.tabs')

    @can('hrm', 'organizasyon.create')
        <div class="card">
            <h2>{{ $def['one'] }} ekle</h2>
            <form method="POST" action="{{ route('hrm.organizasyon.liste.store', ['type' => $type]) }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end;">
                @csrf
                <label>Ad<br><input type="text" name="name" value="{{ old('name') }}" required maxlength="120"></label>
                @if ($type === 'subeler')
                    <label>Şehir<br><input type="text" name="city" value="{{ old('city') }}" maxlength="80"></label>
                    <label>Adres<br><input type="text" name="address" value="{{ old('address') }}" maxlength="255" style="width: 260px;"></label>
                @endif
                <label>Açıklama<br><input type="text" name="description" value="{{ old('description') }}" maxlength="500" style="width: 260px;"></label>
                <button type="submit" class="btn accent">Ekle</button>
            </form>
        </div>
    @endcan

    <div class="card" style="padding: 8px 22px;">
        @if ($items->isEmpty())
            <p class="muted" style="margin: 14px 0;">Henüz kayıt yok.</p>
        @else
            <table>
                <thead><tr><th>Ad</th>@if ($type === 'subeler')<th>Şehir</th><th>Adres</th>@endif<th>Açıklama</th><th>Durum</th><th></th></tr></thead>
                <tbody>
                    @foreach ($items as $item)
                        <tr>
                            @can('hrm', 'organizasyon.update')
                                <td><input form="f{{ $item->id }}" type="text" name="name" value="{{ $item->name }}" required maxlength="120"></td>
                                @if ($type === 'subeler')
                                    <td><input form="f{{ $item->id }}" type="text" name="city" value="{{ $item->city }}" maxlength="80" style="width: 120px;"></td>
                                    <td><input form="f{{ $item->id }}" type="text" name="address" value="{{ $item->address }}" maxlength="255"></td>
                                @endif
                                <td><input form="f{{ $item->id }}" type="text" name="description" value="{{ $item->description }}" maxlength="500"></td>
                            @else
                                <td><strong>{{ $item->name }}</strong></td>
                                @if ($type === 'subeler')<td class="muted">{{ $item->city }}</td><td class="muted">{{ $item->address }}</td>@endif
                                <td class="muted">{{ $item->description }}</td>
                            @endcan
                            <td><span class="pill {{ $item->is_active ? 'active' : 'disabled' }}">{{ $item->is_active ? 'Aktif' : 'Pasif' }}</span></td>
                            <td style="text-align: right; white-space: nowrap;">
                                @can('hrm', 'organizasyon.update')
                                    <button form="f{{ $item->id }}" type="submit" class="btn small ghost">Kaydet</button>
                                    <form method="POST" action="{{ route('hrm.organizasyon.liste.toggle', ['type' => $type, 'id' => $item->id]) }}" class="inline">@csrf @method('PUT')<button type="submit" class="btn small ghost">{{ $item->is_active ? 'Pasif yap' : 'Aktif yap' }}</button></form>
                                @endcan
                                @can('hrm', 'organizasyon.delete')
                                    <form method="POST" action="{{ route('hrm.organizasyon.liste.destroy', ['type' => $type, 'id' => $item->id]) }}" class="inline" onsubmit="return confirm('Silinsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @can('hrm', 'organizasyon.update')
                {{-- Satır formları tablonun dışında; satırdaki alanlar form="fN" ile bunlara bağlanır --}}
                @foreach ($items as $item)
                    <form id="f{{ $item->id }}" method="POST" action="{{ route('hrm.organizasyon.liste.update', ['type' => $type, 'id' => $item->id]) }}" style="display: none;">@csrf @method('PUT')</form>
                @endforeach
            @endcan
        @endif
    </div>
@endsection
