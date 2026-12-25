@extends('hrm::layout')

@section('title', 'Resmi Tatiller')

@section('hrm')
    <div class="head"><h1>Resmi Tatiller</h1></div>
    @include('hrm::izin.tabs')

    <div class="card">
        <form method="GET" action="{{ route('hrm.izin.holidays.index') }}" style="display: flex; gap: 10px; align-items: end; margin: 0;">
            <label>Yıl<br><input type="number" name="yil" value="{{ $year }}" min="2000" max="2100" style="width: 100px;"></label>
            <button type="submit" class="btn">Göster</button>
        </form>
    </div>

    @if ($canEdit)
        <div class="card">
            <h2>Tatil Ekle</h2>
            <form method="POST" action="{{ route('hrm.izin.holidays.store') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0 0 14px;">
                @csrf
                <label>Tarih<br><input type="date" name="date" required style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                <label>Ad<br><input type="text" name="name" required maxlength="100" style="width: 260px;"></label>
                <button type="submit" class="btn accent">Ekle</button>
            </form>
            <form method="POST" action="{{ route('hrm.izin.holidays.fixed') }}" style="margin: 0;">
                @csrf <input type="hidden" name="year" value="{{ $year }}">
                <button type="submit" class="btn ghost small">{{ $year }} için sabit tarihli resmi tatilleri ekle</button>
                <span class="muted" style="font-size: 13px;">Dini bayramlar her yıl değiştiği için elle eklenir.</span>
            </form>
        </div>
    @endif

    <div class="card" style="padding: 8px 22px;">
        @if ($holidays->isEmpty())
            <p class="muted" style="margin: 14px 0;">{{ $year }} yılı için kayıtlı tatil yok.</p>
        @else
            <table>
                <thead><tr><th>Tarih</th><th>Ad</th><th></th></tr></thead>
                <tbody>
                    @foreach ($holidays as $h)
                        <tr>
                            <td>{{ $h->date->format('d.m.Y') }}</td>
                            <td>{{ $h->name }}</td>
                            <td>
                                @if ($canDelete)
                                    <form method="POST" action="{{ route('hrm.izin.holidays.destroy', ['id' => $h->id]) }}" class="inline" onsubmit="return confirm('Tatil silinsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
