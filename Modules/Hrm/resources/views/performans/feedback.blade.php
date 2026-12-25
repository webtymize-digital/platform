@extends('hrm::layout')

@section('title', 'Geri Bildirim')

@section('hrm')
    <div class="head"><h1>Geri Bildirim ve Görüşmeler</h1></div>
    @include('hrm::performans.tabs')

    @if ($canCreate && $targets->isNotEmpty())
        <div class="card">
            <h2>Yeni Kayıt</h2>
            <form method="POST" action="{{ route('hrm.performans.feedback.store') }}">
                @csrf
                <div style="display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 10px;">
                    <label>Kişi<br><select name="employee_id" required>@foreach ($targets as $t)<option value="{{ $t->id }}">{{ $t->fullName() }}</option>@endforeach</select></label>
                    <label>Tür<br><select name="kind">@foreach ($kinds as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
                    <label>Görüşme tarihi<br><input type="date" name="meeting_date" style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                    <label style="display: flex; gap: 6px; align-items: end;"><input type="checkbox" name="visible_to_employee" value="1" checked> Kişi görebilsin</label>
                </div>
                <label style="display: block; margin-bottom: 10px;">Metin<br><textarea name="body" rows="3" required maxlength="5000" style="width: 100%;"></textarea></label>
                <button type="submit" class="btn accent">Ekle</button>
            </form>
        </div>
    @endif

    <div class="card" style="padding: 8px 22px;">
        <form method="GET" action="{{ route('hrm.performans.feedback.index') }}" style="margin: 10px 0;">
            <select name="tur" onchange="this.form.submit()"><option value="all">Tüm türler</option>@foreach (\Modules\Hrm\Models\HrmFeedback::KINDS as $k => $l)<option value="{{ $k }}" @selected($kind === $k)>{{ $l }}</option>@endforeach</select>
        </form>
        @forelse ($rows as $f)
            <div style="border-bottom: 1px solid #eee; padding: 10px 0;">
                <strong>{{ \Modules\Hrm\Models\HrmFeedback::KINDS[$f->kind] }}</strong> · {{ $f->employee->fullName() }} · <span class="muted">{{ $f->author?->fullName() ?? 'Yönetim' }}, {{ $f->created_at->format('d.m.Y') }}@if ($f->meeting_date) · Görüşme: {{ $f->meeting_date->format('d.m.Y') }}@endif</span>
                @if (! $f->visible_to_employee)<span class="pill disabled">Kişiye kapalı</span>@endif
                <div style="white-space: pre-line;">{{ $f->body }}</div>
                @if ($f->author_user_id === $userId || $manage)
                    <form method="POST" action="{{ route('hrm.performans.feedback.destroy', ['id' => $f->id]) }}" class="inline" onsubmit="return confirm('Kayıt silinsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>
                @endif
            </div>
        @empty
            <p class="muted" style="padding: 14px 0;">Kayıt yok.</p>
        @endforelse
        <div style="padding: 10px 0;">{{ $rows->links() }}</div>
    </div>
@endsection
