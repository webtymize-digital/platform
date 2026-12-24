@extends('hrm::layout')

@section('title', 'Görüşmeler')

@section('hrm')
    <div class="head"><h1>Görüşmeler</h1></div>
    @include('hrm::ise_alim.tabs')

    <div class="card" style="padding: 8px 22px;">
        <form method="GET" action="{{ route('hrm.ise_alim.interviews.index') }}" style="margin: 10px 0;">
            <select name="zaman" onchange="this.form.submit()">
                <option value="upcoming" @selected($when === 'upcoming')>Yaklaşanlar</option>
                <option value="past" @selected($when === 'past')>Geçmiş</option>
            </select>
        </form>
        @if ($rows->isEmpty())
            <p class="muted" style="padding: 14px 0;">Görüşme yok.</p>
        @else
            <table>
                <thead><tr><th>Tarih</th><th>Aday</th><th>İlan</th><th>Görüşmeci</th><th>Yer</th><th>Sonuç</th></tr></thead>
                <tbody>
                    @foreach ($rows as $i)
                        <tr>
                            <td>{{ $i->scheduled_at->format('d.m.Y H:i') }}</td>
                            <td><a href="{{ route('hrm.ise_alim.candidates.show', ['id' => $i->application->candidate_id]) }}">{{ $i->application->candidate->fullName() }}</a></td>
                            <td>{{ $i->application->posting?->title ?? 'Aday havuzu' }}</td>
                            <td>{{ $i->interviewer?->fullName() }}</td>
                            <td>{{ $i->location }}</td>
                            <td>{{ \Modules\Hrm\Models\HrmInterview::RESULT_LABELS[$i->result] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div style="padding: 10px 0;">{{ $rows->links() }}</div>
        @endif
    </div>
@endsection
