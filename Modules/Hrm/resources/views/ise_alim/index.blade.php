@extends('hrm::layout')

@section('title', 'İşe alım')

@section('hrm')
    <div class="head">
        <h1>İşe Alım ve Aday Takibi</h1>
        @if ($canCreate)<a href="{{ route('hrm.ise_alim.candidates.create') }}" class="btn accent">Aday ekle</a>@endif
    </div>
    @include('hrm::ise_alim.tabs')

    <div class="card">
        <form method="GET" action="{{ route('hrm.ise_alim.index') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0;">
            <label>İlan<br>
                <select name="ilan">
                    <option value="0">Tüm ilanlar</option>
                    @foreach ($postings as $p)<option value="{{ $p->id }}" @selected($postingId === $p->id)>{{ $p->title }}</option>@endforeach
                </select>
            </label>
            <label>Göster<br>
                <select name="goster">
                    <option value="open" @selected($show === 'open')>Süreci devam edenler</option>
                    <option value="closed" @selected($show === 'closed')>Sonuçlananlar</option>
                </select>
            </label>
            <button type="submit" class="btn">Filtrele</button>
        </form>
        @if ($limited)<p class="muted" style="font-size: 13px; margin-bottom: 0;">İlk 400 başvuru gösteriliyor. İlan seçerek daraltın.</p>@endif
    </div>

    @if ($show === 'open')
        <div style="display: flex; gap: 12px; overflow-x: auto; align-items: flex-start;">
            @foreach ($columns as $key => $col)
                <div class="card" style="min-width: 220px; flex: 1;">
                    <h2 style="font-size: 15px; margin-top: 0;">{{ $col['label'] }} <span class="muted">({{ $col['apps']->count() }})</span></h2>
                    @forelse ($col['apps'] as $a)
                        <div style="border: 1px solid #e6e6ec; border-radius: 8px; padding: 8px 10px; margin-bottom: 8px;">
                            <a href="{{ route('hrm.ise_alim.candidates.show', ['id' => $a->candidate_id]) }}"><strong>{{ $a->candidate->fullName() }}</strong></a>
                            <div class="muted" style="font-size: 12px;">{{ $a->posting?->title ?? 'Aday havuzu' }} · {{ $a->applied_at->format('d.m.Y') }}</div>
                        </div>
                    @empty
                        <p class="muted" style="font-size: 13px;">Yok</p>
                    @endforelse
                </div>
            @endforeach
        </div>
    @else
        <div class="card" style="padding: 8px 22px;">
            @if ($closed->isEmpty())
                <p class="muted" style="padding: 14px 0;">Kayıt yok.</p>
            @else
                <table>
                    <thead><tr><th>Aday</th><th>İlan</th><th>Sonuç</th><th>Neden</th><th>Kapanış</th></tr></thead>
                    <tbody>
                        @foreach ($closed as $a)
                            <tr>
                                <td><a href="{{ route('hrm.ise_alim.candidates.show', ['id' => $a->candidate_id]) }}">{{ $a->candidate->fullName() }}</a></td>
                                <td>{{ $a->posting?->title ?? 'Aday havuzu' }}</td>
                                <td>{{ \Modules\Hrm\Models\HrmApplication::OUTCOME_LABELS[$a->outcome] }}</td>
                                <td>{{ $a->reject_reason }}</td>
                                <td>{{ $a->closed_at?->format('d.m.Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @endif
@endsection
