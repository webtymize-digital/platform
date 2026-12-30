@extends('hrm::layout')

@section('title', $cycle->name)

@section('hrm')
    <div class="head"><h1>{{ $cycle->name }}</h1></div>
    @include('hrm::performans.tabs')

    <p class="muted" style="margin-top: 0;">{{ $cycle->department?->name ?? $cycle->form?->displayName() }} · {{ \Modules\Hrm\Models\HrmReviewCycle::TYPE_LABELS[$cycle->type] ?? '' }} · {{ \Modules\Hrm\Models\HrmReviewCycle::STATUS_LABELS[$cycle->status] }}</p>

    <div class="card" style="padding: 8px 22px;">
        <table>
            <thead><tr><th>Değerlendirilen</th><th>Değerlendiren</th><th>Tür</th><th>Durum</th><th>Puan</th></tr></thead>
            <tbody>
                @forelse ($reviews as $r)
                    <tr>
                        <td><a href="{{ route('hrm.performans.result', ['cycleId' => $cycle->id, 'employeeId' => $r->employee_id]) }}">{{ $r->employee->fullName() }}</a></td>
                        <td>{{ $r->reviewer->fullName() }}</td>
                        <td>{{ \Modules\Hrm\Models\HrmReview::TYPES[$r->type] }}</td>
                        <td>{{ $r->status === 'submitted' ? 'Gönderildi' : 'Bekliyor' }}</td>
                        <td>{{ $r->score }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted">Bu dönemde atanmış değerlendirme yok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
