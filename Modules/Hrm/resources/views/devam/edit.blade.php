@extends('hrm::layout')

@section('title', 'Kaydı Düzelt')

@section('hrm')
    <div class="head"><h1>{{ $entry->employee->fullName() }} – kaydı düzelt</h1></div>
    @include('hrm::devam.tabs')

    <div class="card" style="max-width: 640px;">
        <form method="POST" action="{{ route('hrm.devam.entries.update', ['id' => $entry->id]) }}">
            @csrf @method('PUT')
            <div style="display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 12px;">
                <label>Giriş<br><input type="datetime-local" name="clock_in" value="{{ old('clock_in', $entry->clock_in->format('Y-m-d\TH:i')) }}" required style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                <label>Çıkış<br><input type="datetime-local" name="clock_out" value="{{ old('clock_out', $entry->clock_out?->format('Y-m-d\TH:i')) }}" style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
            </div>
            <label style="display: block; margin-bottom: 14px;">Düzeltme gerekçesi<br><input type="text" name="reason" value="{{ old('reason') }}" required maxlength="255" style="width: 420px; max-width: 100%;"></label>
            <button type="submit" class="btn accent">Kaydet</button>
            <a href="{{ route('hrm.devam.index') }}" class="btn ghost">Vazgeç</a>
        </form>
    </div>

    <div class="card" style="padding: 8px 22px;">
        <h2 style="margin-top: 14px;">Değişiklik geçmişi</h2>
        <table>
            <thead><tr><th>Zaman</th><th>İşlem</th><th>Ayrıntı</th><th>Gerekçe</th></tr></thead>
            <tbody>
                @foreach ($entry->logs as $log)
                    <tr>
                        <td>{{ $log->created_at->format('d.m.Y H:i') }}</td>
                        <td>{{ ['created' => 'Oluşturuldu', 'edited' => 'Düzenlendi', 'approved' => 'Onaylandı', 'rejected' => 'Reddedildi'][$log->action] ?? $log->action }}</td>
                        <td>{{ $log->detail }}</td>
                        <td>{{ $log->reason }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
