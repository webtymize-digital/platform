@extends('hrm::layout')

@section('title', 'Geri Bildirim')

@section('hrm')
    <style>
        .fb-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 18px 22px; margin-bottom: 20px; }
        .fb-field { display: flex; flex-direction: column; gap: 7px; }
        .fb-field > span { font-size: 13px; font-weight: 500; }
        .fb-field select, .fb-field input[type=date] { width: 100%; box-sizing: border-box; }
        .fb-check { display: flex; align-items: center; gap: 10px; height: 40px; padding: 0 12px; border: 1px solid #d9d9e2; border-radius: 9px; background: #fff; font-size: 14px; cursor: pointer; }
        .fb-check input { margin: 0; }
        .fb-text { display: flex; flex-direction: column; gap: 7px; margin-bottom: 20px; }
        .fb-text textarea { width: 100%; box-sizing: border-box; min-height: 110px; }
        .fb-item { display: flex; gap: 16px; justify-content: space-between; align-items: flex-start; padding: 18px 0; border-bottom: 1px solid #eee; }
        .fb-item:last-child { border-bottom: 0; }
        .fb-head { display: flex; flex-wrap: wrap; gap: 6px 12px; align-items: center; margin-bottom: 8px; }
        .fb-meta { color: #6b6b7b; font-size: 13px; }
        .fb-body { white-space: pre-line; line-height: 1.6; }
        .fb-filter { margin: 14px 0 4px; }
    </style>
    <div class="head"><h1>Geri Bildirim ve Görüşmeler</h1></div>
    @include('hrm::performans.tabs')

    @if ($canCreate && $targets->isNotEmpty())
        <div class="card">
            <h2 style="margin-bottom: 18px;">Yeni Kayıt</h2>
            <form method="POST" action="{{ route('hrm.performans.feedback.store') }}">
                @csrf
                <div class="fb-grid">
                    <label class="fb-field"><span>Kişi</span><select name="employee_id" required>@foreach ($targets as $t)<option value="{{ $t->id }}">{{ $t->fullName() }}</option>@endforeach</select></label>
                    <label class="fb-field"><span>Tür</span><select name="kind">@foreach ($kinds as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
                    <label class="fb-field"><span>Görüşme tarihi</span><input type="date" name="meeting_date"></label>
                    <div class="fb-field"><span>Görünürlük</span><label class="fb-check"><input type="checkbox" name="visible_to_employee" value="1" checked> Kişi görebilsin</label></div>
                </div>
                <label class="fb-text"><span style="font-size: 13px; font-weight: 500;">Metin</span><textarea name="body" rows="4" required maxlength="5000"></textarea></label>
                <button type="submit" class="btn accent">Ekle</button>
            </form>
        </div>
    @endif

    <div class="card" style="padding: 8px 22px;">
        <form method="GET" action="{{ route('hrm.performans.feedback.index') }}" class="fb-filter">
            <select name="tur" onchange="this.form.submit()"><option value="all">Tüm türler</option>@foreach (\Modules\Hrm\Models\HrmFeedback::KINDS as $k => $l)<option value="{{ $k }}" @selected($kind === $k)>{{ $l }}</option>@endforeach</select>
        </form>
        @forelse ($rows as $f)
            <div class="fb-item">
                <div style="min-width: 0;">
                    <div class="fb-head">
                        <strong>{{ \Modules\Hrm\Models\HrmFeedback::KINDS[$f->kind] }}</strong>
                        <span>{{ $f->employee->fullName() }}</span>
                        @if (! $f->visible_to_employee)<span class="pill disabled">Kişiye kapalı</span>@endif
                    </div>
                    <div class="fb-meta" style="margin-bottom: 8px;">{{ $f->author?->fullName() ?? 'Yönetim' }}, {{ $f->created_at->timezone('Europe/Istanbul')->format('d.m.Y') }}@if ($f->meeting_date) · Görüşme: {{ $f->meeting_date->format('d.m.Y') }}@endif</div>
                    <div class="fb-body">{{ $f->body }}</div>
                </div>
                @if ($f->author_user_id === $userId || $manage)
                    <form method="POST" action="{{ route('hrm.performans.feedback.destroy', ['id' => $f->id]) }}" style="margin: 0;" onsubmit="return confirm('Kayıt silinsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>
                @endif
            </div>
        @empty
            <p class="muted" style="padding: 14px 0;">Kayıt yok.</p>
        @endforelse
        <div style="padding: 10px 0;">{{ $rows->links() }}</div>
    </div>
@endsection
