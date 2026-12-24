@extends('hrm::layout')

@section('title', 'Devam takibi')

@section('hrm')
    <div class="head"><h1>Çalışma Süresi ve Devam Takibi</h1></div>
    @include('hrm::devam.tabs')

    @if ($own)
        <div class="card">
            <h2>Bugün</h2>
            @if ($openEntry)
                <p>Girişiniz açık: <strong>{{ $openEntry->clock_in->format('d.m.Y H:i') }}</strong></p>
                <form method="POST" action="{{ route('hrm.devam.clock-out') }}" style="margin: 0;">@csrf<button type="submit" class="btn accent">Çıkış yap</button></form>
            @else
                <p class="muted">Açık girişiniz yok.</p>
                <form method="POST" action="{{ route('hrm.devam.clock-in') }}" style="margin: 0;">@csrf<button type="submit" class="btn accent">Giriş yap</button></form>
            @endif
        </div>
    @endif

    @if ($canCreate)
        <div class="card">
            <h2>Elle kayıt ekle</h2>
            <form method="POST" action="{{ route('hrm.devam.entries.store') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0;">
                @csrf
                <label>Personel<br>
                    <select name="employee_id" required>
                        <option value="">Seçin</option>
                        @foreach ($employees as $e)
                            <option value="{{ $e->id }}">{{ $e->fullName() }} ({{ $e->employee_number }})</option>
                        @endforeach
                    </select>
                </label>
                <label>Giriş<br><input type="datetime-local" name="clock_in" required style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                <label>Çıkış<br><input type="datetime-local" name="clock_out" style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                <label>Gerekçe<br><input type="text" name="note" required maxlength="255" style="width: 240px;"></label>
                <button type="submit" class="btn">Kaydet</button>
            </form>
            <p class="muted" style="font-size: 13px; margin-bottom: 0;">Onay yetkiniz yoksa ya da kendi adınıza giriyorsanız kayıt yönetici onayına gönderilir.</p>
        </div>
    @endif

    <div class="card">
        <form method="GET" action="{{ route('hrm.devam.index') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0;">
            <label>Başlangıç<br><input type="date" name="baslangic" value="{{ $filters['from'] }}" style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
            <label>Bitiş<br><input type="date" name="bitis" value="{{ $filters['to'] }}" style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
            <label>Durum<br>
                <select name="durum">
                    <option value="all" @selected($filters['status'] === 'all')>Tümü</option>
                    @foreach (\Modules\Hrm\Models\HrmTimeEntry::STATUS_LABELS as $key => $label)
                        <option value="{{ $key }}" @selected($filters['status'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="btn">Filtrele</button>
            @if ($pendingCount > 0)<a href="{{ route('hrm.devam.index', ['durum' => 'pending', 'baslangic' => '2000-01-01', 'bitis' => now()->toDateString()]) }}" class="btn ghost">Onay bekleyenler ({{ $pendingCount }})</a>@endif
        </form>
    </div>

    <div class="card" style="padding: 8px 22px;">
        @if ($entries->isEmpty())
            <p class="muted" style="padding: 14px 0;">Kayıt yok.</p>
        @else
            <table>
                <thead><tr><th>Personel</th><th>Giriş</th><th>Çıkış</th><th>Süre</th><th>Kaynak</th><th>Durum</th><th></th></tr></thead>
                <tbody>
                    @foreach ($entries as $en)
                        <tr>
                            <td>{{ $en->employee->fullName() }}<br><span class="muted" style="font-size: 12px;">{{ $en->employee->employee_number }}</span></td>
                            <td>{{ $en->clock_in->format('d.m.Y H:i') }}</td>
                            <td>{{ $en->clock_out?->format('d.m.Y H:i') ?? 'Açık' }}</td>
                            <td>{{ $en->minutes() !== null ? \Modules\Hrm\Support\Timesheet::fmt($en->minutes()) : '—' }}</td>
                            <td>{{ $en->source === 'web' ? 'Web' : 'Elle' }}@if ($en->note)<br><span class="muted" style="font-size: 12px;">{{ $en->note }}</span>@endif</td>
                            <td><span class="pill {{ $en->status === 'approved' ? 'active' : ($en->status === 'pending' ? 'role' : 'disabled') }}">{{ \Modules\Hrm\Models\HrmTimeEntry::STATUS_LABELS[$en->status] }}</span></td>
                            <td style="white-space: nowrap;">
                                @if ($en->can_decide)
                                    <form method="POST" action="{{ route('hrm.devam.entries.approve', ['id' => $en->id]) }}" class="inline">@csrf<button type="submit" class="btn small">Onayla</button></form>
                                    <form method="POST" action="{{ route('hrm.devam.entries.reject', ['id' => $en->id]) }}" class="inline" style="display: inline-flex; gap: 4px;">@csrf<input type="text" name="reason" placeholder="Ret gerekçesi" required maxlength="255" style="width: 130px;"><button type="submit" class="btn small danger">Reddet</button></form>
                                @endif
                                @if ($en->can_edit)<a href="{{ route('hrm.devam.entries.edit', ['id' => $en->id]) }}" class="btn small ghost">Düzelt</a>@endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div style="padding: 10px 0;">{{ $entries->links() }}</div>
        @endif
    </div>
@endsection
