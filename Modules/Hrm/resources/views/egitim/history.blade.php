@extends('hrm::layout')

@section('title', 'Eğitim Geçmişi')

@section('hrm')
    <div class="head"><h1>{{ $isOwn ? 'Eğitim Geçmişim' : $employee->fullName().' – Eğitim Geçmişi' }}</h1></div>
    @include('hrm::egitim.tabs')

    <div class="card"><strong>{{ $rows->where('completed', true)->count() }}</strong> tamamlanan eğitim · <strong>{{ rtrim(rtrim(number_format($hours, 1, ',', '.'), '0'), ',') ?: '0' }}</strong> saat</div>

    <div class="card" style="padding: 8px 22px;">
        <table>
            <thead><tr><th>Eğitim</th><th>Tarih</th><th>Katılım</th><th>Tamamlama</th></tr></thead>
            <tbody>
                @forelse ($rows as $p)
                    <tr>
                        <td><a href="{{ route('hrm.egitim.show', ['id' => $p->training_id]) }}">{{ $p->training->title }}</a>@if ($p->training->status === 'cancelled') <span class="pill disabled">İptal</span>@endif</td>
                        <td>{{ $p->training->start_date->format('d.m.Y') }}</td>
                        <td>{{ \Modules\Hrm\Models\HrmTrainingParticipant::ATTENDANCE_LABELS[$p->attendance] }}</td>
                        <td>{{ $p->completed ? 'Tamamladı' : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="muted">Eğitim kaydı yok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($certificates->isNotEmpty())
        <div class="card" style="padding: 8px 22px;">
            <h2 style="margin-top: 14px;">Sertifikalar</h2>
            <table>
                <thead><tr><th>Sertifika</th><th>Veren</th><th>Geçerlilik sonu</th><th>Durum</th></tr></thead>
                <tbody>@foreach ($certificates as $c)<tr><td>{{ $c->title }}</td><td>{{ $c->issuer }}</td><td>{{ $c->valid_until?->format('d.m.Y') }}</td><td>{{ \Modules\Hrm\Models\HrmCertificate::STATE_LABELS[$c->state($days)] }}</td></tr>@endforeach</tbody>
            </table>
        </div>
    @endif
@endsection
