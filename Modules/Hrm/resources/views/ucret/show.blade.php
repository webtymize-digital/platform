@extends('hrm::layout')

@section('title', 'Ücret – '.$employee->fullName())

@section('hrm')
    <div class="head"><h1>{{ $employee->fullName() }}</h1></div>
    @include('hrm::ucret.tabs')

    <div class="card">
        <h2>Güncel Ücret</h2>
        @if ($current)
            <p>Brüt <strong>{{ \Modules\Hrm\Support\SalaryLookup::money($current->grossValue(), $current->currency) }}</strong>
                @if ($current->netValue() !== null) · Net <strong>{{ \Modules\Hrm\Support\SalaryLookup::money($current->netValue(), $current->currency) }}</strong>@endif
                · {{ \Modules\Hrm\Models\HrmSalary::PERIODS[$current->period] }} · {{ $current->effective_date->format('d.m.Y') }} tarihinden beri</p>
        @else
            <p class="muted">Yürürlükte onaylı ücret kaydı yok.</p>
        @endif
    </div>

    @if ($canCreate)
        <div class="card">
            <h2>Yeni ücret kaydı{{ $approvalOn ? ' (onaya gider)' : '' }}</h2>
            <form method="POST" action="{{ route('hrm.ucret.store', ['employee' => $employee->id]) }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0;">
                @csrf
                <label>Yürürlük tarihi<br><input type="date" name="effective_date" value="{{ old('effective_date', today()->toDateString()) }}" required></label>
                <label>Brüt<br><input type="number" step="0.01" min="0" name="gross" value="{{ old('gross') }}" required style="width: 130px;"></label>
                <label>Net<br><input type="number" step="0.01" min="0" name="net" value="{{ old('net') }}" style="width: 130px;"></label>
                <label>Dönem<br><select name="period">@foreach (\Modules\Hrm\Models\HrmSalary::PERIODS as $k => $l)<option value="{{ $k }}" @selected(old('period', 'aylik') === $k)>{{ $l }}</option>@endforeach</select></label>
                <label>Para birimi<br><select name="currency">@foreach (['TRY' => '₺ TRY', 'USD' => '$ USD', 'EUR' => '€ EUR'] as $k => $l)<option value="{{ $k }}" @selected(old('currency', 'TRY') === $k)>{{ $l }}</option>@endforeach</select></label>
                <label>Gerekçe<br><input type="text" name="reason" value="{{ old('reason') }}" maxlength="255" style="width: 220px;" placeholder="Zam, terfi…"></label>
                <button type="submit" class="btn accent">Kaydet</button>
            </form>
        </div>
    @endif

    <div class="card" style="padding: 8px 22px;">
        <h2>Ücret Geçmişi</h2>
        @if ($history->isEmpty())
            <p class="muted" style="margin: 14px 0;">Henüz kayıt yok.</p>
        @else
            <table>
                <thead><tr><th>Yürürlük</th><th>Brüt</th><th>Net</th><th>Dönem</th><th>Gerekçe</th><th>Durum</th></tr></thead>
                <tbody>
                    @foreach ($history as $h)
                        <tr>
                            <td>{{ $h->effective_date->format('d.m.Y') }}</td>
                            <td>{{ \Modules\Hrm\Support\SalaryLookup::money($h->grossValue(), $h->currency) }}</td>
                            <td>{{ \Modules\Hrm\Support\SalaryLookup::money($h->netValue(), $h->currency) }}</td>
                            <td>{{ \Modules\Hrm\Models\HrmSalary::PERIODS[$h->period] }}</td>
                            <td>{{ $h->reason ?? '—' }}@if ($h->decision_note)<br><span class="muted" style="font-size: 12px;">{{ $h->decision_note }}</span>@endif</td>
                            <td><span class="pill {{ $h->status === 'approved' ? 'active' : ($h->status === 'pending' ? 'role' : 'disabled') }}">{{ \Modules\Hrm\Models\HrmSalary::STATUS_LABELS[$h->status] }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @if ($benefitsOn)
        <div class="card" style="padding: 8px 22px;">
            <h2>Yan Haklar</h2>
            @if ($benefits->isEmpty())
                <p class="muted" style="margin: 14px 0;">Yan hak kaydı yok.</p>
            @else
                <table>
                    <thead><tr><th>Yan hak</th><th>Tutar</th><th>Başlangıç</th><th>Bitiş</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($benefits as $b)
                            <tr>
                                <td>{{ $b->type->name }}@if ($b->note)<br><span class="muted" style="font-size: 12px;">{{ $b->note }}</span>@endif</td>
                                <td>{{ $b->amount === null ? '—' : \Modules\Hrm\Support\SalaryLookup::money((float) $b->amount) }} <span class="muted" style="font-size: 12px;">{{ \Modules\Hrm\Models\HrmEmployeeBenefit::PERIODS[$b->period] }}</span></td>
                                <td>{{ $b->starts_on->format('d.m.Y') }}</td>
                                <td>{{ $b->ends_on?->format('d.m.Y') ?? ($b->isActive() ? 'Devam ediyor' : '—') }}</td>
                                <td style="white-space: nowrap;">
                                    @if ($canUpdate && ! $b->ends_on)
                                        <form method="POST" action="{{ route('hrm.ucret.benefits.end', ['id' => $b->id]) }}" class="inline">@csrf @method('PUT')<input type="date" name="ends_on" value="{{ today()->toDateString() }}" required><button type="submit" class="btn small ghost">Sonlandır</button></form>
                                    @endif
                                    @if ($canDelete)
                                        <form method="POST" action="{{ route('hrm.ucret.benefits.destroy', ['id' => $b->id]) }}" class="inline" onsubmit="return confirm('Yan hak kaydı silinsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        @if ($canCreate)
            <div class="card">
                <h2>Yan Hak Ekle</h2>
                <form method="POST" action="{{ route('hrm.ucret.benefits.store', ['employee' => $employee->id]) }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0;">
                    @csrf
                    <label>Tür<br><select name="benefit_type_id" required><option value="">Seçin</option>@foreach ($benefitTypes as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></label>
                    <label>Tutar<br><input type="number" step="0.01" min="0" name="amount" style="width: 120px;"></label>
                    <label>Dönem<br><select name="period">@foreach (\Modules\Hrm\Models\HrmEmployeeBenefit::PERIODS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
                    <label>Başlangıç<br><input type="date" name="starts_on" value="{{ today()->toDateString() }}" required></label>
                    <label>Bitiş<br><input type="date" name="ends_on"></label>
                    <label>Not<br><input type="text" name="note" maxlength="255" style="width: 180px;"></label>
                    <button type="submit" class="btn accent">Ekle</button>
                </form>
            </div>
        @endif
    @endif
@endsection
