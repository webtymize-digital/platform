@extends('hrm::layout')

@section('title', $goal->title)

@section('hrm')
    <div class="head"><h1>{{ $goal->title }}</h1></div>
    @include('hrm::performans.tabs')

    <div class="card">
        <p>{{ $goal->scope_type === 'department' ? 'Departman: '.$goal->department?->name : $goal->employee?->fullName() }} · <span class="pill role">{{ \Modules\Hrm\Models\HrmGoal::STATUS_LABELS[$goal->status] }}</span>@if ($goal->due_date) · Bitiş: {{ $goal->due_date->format('d.m.Y') }}@endif</p>
        @if ($goal->description)<p style="white-space: pre-line;">{{ $goal->description }}</p>@endif
        <div style="background: #eee; border-radius: 6px; height: 10px; max-width: 420px;"><div style="background: var(--accent, #d97757); width: {{ $goal->progress() }}%; height: 10px; border-radius: 6px;"></div></div>
        <p class="muted">%{{ $goal->progress() }} · {{ rtrim(rtrim(number_format($goal->current_value, 2, ',', '.'), '0'), ',') }} / {{ rtrim(rtrim(number_format($goal->target_value, 2, ',', '.'), '0'), ',') }} {{ $goal->unit }}</p>
        @if ($goal->decision_note)<p class="muted">Karar notu: {{ $goal->decision_note }}</p>@endif

        @if ($canProgress)
            <form method="POST" action="{{ route('hrm.performans.goals.progress', ['id' => $goal->id]) }}" style="display: flex; gap: 8px; flex-wrap: wrap; align-items: end; margin: 0 0 10px;">
                @csrf
                <label>Güncel değer<br><input type="number" step="0.01" min="0" name="value" value="{{ $goal->current_value }}" required style="width: 130px;"></label>
                <label>Not<br><input type="text" name="note" maxlength="255"></label>
                <button type="submit" class="btn small">İlerlemeyi Kaydet</button>
            </form>
            <form method="POST" action="{{ route('hrm.performans.goals.complete', ['id' => $goal->id]) }}" class="inline">@csrf<button type="submit" class="btn small ghost">Tamamlandı Say</button></form>
        @endif
        @if ($canCancel)
            <form method="POST" action="{{ route('hrm.performans.goals.cancel', ['id' => $goal->id]) }}" class="inline" onsubmit="return confirm('Hedef iptal edilsin mi?')">@csrf<button type="submit" class="btn small danger">İptal Et</button></form>
        @endif
        @if ($canDecide)
            <form method="POST" action="{{ route('hrm.performans.goals.approve', ['id' => $goal->id]) }}" class="inline">@csrf<button type="submit" class="btn small">Onayla</button></form>
            <form method="POST" action="{{ route('hrm.performans.goals.reject', ['id' => $goal->id]) }}" class="inline" style="display: inline-flex; gap: 4px;">@csrf<input type="text" name="decision_note" placeholder="Ret gerekçesi" required maxlength="255"><button type="submit" class="btn small danger">Reddet</button></form>
        @endif
    </div>

    <div class="card" style="padding: 8px 22px;">
        <h2 style="margin-top: 14px;">İlerleme Geçmişi</h2>
        @forelse ($goal->updates as $u)
            <div style="font-size: 13px; margin-bottom: 4px;">{{ $u->created_at->format('d.m.Y H:i') }} · {{ rtrim(rtrim(number_format($u->value, 2, ',', '.'), '0'), ',') }} {{ $goal->unit }} @if ($u->note)· {{ $u->note }}@endif</div>
        @empty
            <p class="muted">Kayıt yok.</p>
        @endforelse
    </div>
@endsection
