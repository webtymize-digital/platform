@extends('hrm::layout')

@section('title', 'İzin türleri')

@section('hrm')
    <div class="head"><h1>İzin türleri</h1></div>
    @include('hrm::izin.tabs')

    <div class="card">
        <h2>Yeni izin türü</h2>
        @include('hrm::izin.type-fields', ['type' => null, 'action' => route('hrm.izin.types.store'), 'method' => 'POST', 'tiers' => $tiers])
    </div>

    <div class="card" style="padding: 8px 22px;">
        <table>
            <thead><tr><th>Ad</th><th>Ücret</th><th>Hak</th><th>Durum</th><th></th></tr></thead>
            <tbody>
                @foreach ($types as $t)
                    <tr>
                        <td>{{ $t->name }}</td>
                        <td>{{ $t->is_paid ? 'Ücretli' : 'Ücretsiz' }}</td>
                        <td>
                            @if ($t->accrual === 'fixed')
                                Yılda {{ \Modules\Hrm\Support\LeaveCalculator::fmt($t->annual_days) }} gün
                            @elseif ($t->accrual === 'seniority')
                                @foreach (($t->seniority_tiers ?: \Modules\Hrm\Support\LeaveCalculator::DEFAULT_TIERS) as $tier){{ $tier['years'] }}+ yıl: {{ \Modules\Hrm\Support\LeaveCalculator::fmt((float) $tier['days']) }} gün{{ $loop->last ? '' : ' · ' }}@endforeach
                            @else
                                <span class="muted">Sınırsız</span>
                            @endif
                        </td>
                        <td><span class="pill {{ $t->is_active ? 'active' : 'disabled' }}">{{ $t->is_active ? 'Aktif' : 'Pasif' }}</span></td>
                        <td style="white-space: nowrap;">
                            <a href="{{ route('hrm.izin.types.edit', ['id' => $t->id]) }}" class="btn small ghost">Düzenle</a>
                            <form method="POST" action="{{ route('hrm.izin.types.toggle', ['id' => $t->id]) }}" class="inline">@csrf @method('PUT')<button type="submit" class="btn small ghost">{{ $t->is_active ? 'Pasif yap' : 'Aktif yap' }}</button></form>
                            @can('hrm', 'izin.delete')
                                <form method="POST" action="{{ route('hrm.izin.types.destroy', ['id' => $t->id]) }}" class="inline" onsubmit="return confirm('Bu izin türü silinsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>
                            @endcan
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
