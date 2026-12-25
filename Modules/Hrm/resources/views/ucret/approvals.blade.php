@extends('hrm::layout')

@section('title', 'Ücret Onayları')

@section('hrm')
    <div class="head"><h1>Ücret Değişikliği Onayları</h1></div>
    @include('hrm::ucret.tabs')

    <div class="card" style="padding: 8px 22px;">
        @if ($rows->isEmpty())
            <p class="muted" style="margin: 14px 0;">Onay bekleyen kayıt yok.</p>
        @else
            <table>
                <thead><tr><th>Personel</th><th>Mevcut brüt</th><th>Yeni brüt</th><th>Yürürlük</th><th>Gerekçe</th><th></th></tr></thead>
                <tbody>
                    @foreach ($rows as $r)
                        @php
                            $cur = $current->get($r->employee_id);
                            $blocked = ! $isAdmin && ($r->requested_by_user_id === $userId || $ownEmployeeId === $r->employee_id);
                        @endphp
                        <tr>
                            <td>{{ $r->employee->fullName() }}</td>
                            <td>{{ $cur ? \Modules\Hrm\Support\SalaryLookup::money($cur->grossValue(), $cur->currency) : '—' }}</td>
                            <td>{{ \Modules\Hrm\Support\SalaryLookup::money($r->grossValue(), $r->currency) }}</td>
                            <td>{{ $r->effective_date->format('d.m.Y') }}</td>
                            <td>{{ $r->reason ?? '—' }}</td>
                            <td style="white-space: nowrap;">
                                @if ($blocked)
                                    <span class="muted" style="font-size: 12px;">Başka bir yetkili karar vermeli</span>
                                @else
                                    <form method="POST" action="{{ route('hrm.ucret.approve', ['id' => $r->id]) }}" class="inline">@csrf<button type="submit" class="btn small">Onayla</button></form>
                                    <form method="POST" action="{{ route('hrm.ucret.reject', ['id' => $r->id]) }}" class="inline">@csrf
                                        <input type="text" name="decision_note" placeholder="Red gerekçesi" maxlength="500" required style="width: 130px;">
                                        <button type="submit" class="btn small danger">Reddet</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
