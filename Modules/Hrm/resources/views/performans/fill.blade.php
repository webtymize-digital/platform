@extends('hrm::layout')

@section('title', 'Değerlendirme')

@section('hrm')
    <style>
        .rv-list { display: flex; flex-direction: column; gap: 14px; }
        .rv-item { border: 1px solid #e4e4ea; border-radius: 12px; padding: 16px 18px; background: #fff; display: grid; grid-template-columns: minmax(0, 1fr) 170px; gap: 14px 20px; align-items: start; }
        .rv-item.done { background: #fafafd; }
        .rv-title { font-weight: 600; font-size: 15px; line-height: 1.4; padding-top: 8px; }
        .rv-score { display: flex; flex-direction: column; gap: 5px; }
        .rv-score span { font-size: 12px; color: #6b6b7b; }
        .rv-score .rv-num { display: flex; align-items: center; gap: 8px; }
        .rv-score input { width: 100%; box-sizing: border-box; text-align: center; font-weight: 600; }
        .rv-score .rv-max { color: #6b6b7b; font-size: 13px; white-space: nowrap; }
        .rv-note { grid-column: 1 / -1; }
        .rv-note input { width: 100%; box-sizing: border-box; }
        .rv-general { margin: 32px 0 0 !important; display: flex !important; flex-direction: column; gap: 6px; }
        .rv-general textarea { width: 100%; box-sizing: border-box; }
        @media (max-width: 640px) { .rv-item { grid-template-columns: 1fr; } .rv-title { padding-top: 0; } }
    </style>
    <div class="head"><h1>{{ $review->cycle->name }} – {{ $review->type === 'self' ? 'Öz Değerlendirme' : $review->employee->fullName() }}</h1></div>
    @include('hrm::performans.tabs')

    <div class="card" style="max-width: 820px;">
        <form method="POST" action="{{ route('hrm.performans.submit', ['id' => $review->id]) }}">
            @csrf
            <div class="rv-list">
                @foreach ($items as $item)
                    @php($a = $answers->get($item->id))
                    <div class="rv-item {{ $locked ? 'done' : '' }}">
                        <div class="rv-title">{{ $item->title }}</div>
                        <label class="rv-score">
                            <span>Puan</span>
                            <span class="rv-num"><input type="number" name="scores[{{ $item->id }}]" value="{{ old("scores.{$item->id}", $a?->score) }}" min="0" max="100" step="1" inputmode="numeric" placeholder="0-100" @disabled($locked) required><em class="rv-max" style="font-style: normal;">/ 100</em></span>
                        </label>
                        <div class="rv-note"><input type="text" name="comments[{{ $item->id }}]" value="{{ old("comments.{$item->id}", $a?->comment) }}" maxlength="500" placeholder="Değerlendirme" @disabled($locked)></div>
                    </div>
                @endforeach
            </div>
            <label class="rv-general">Genel Değerlendirme<textarea name="comment" rows="4" maxlength="5000" @disabled($locked)>{{ old('comment', $review->comment) }}</textarea></label>
            <div style="margin-top: 16px; display: flex; gap: 8px;">
                @unless ($locked)<button type="submit" class="btn accent" onclick="return confirm('Gönderdikten sonra değiştiremezsiniz. Gönderilsin mi?')">Gönder</button>@endunless
                <a href="{{ route('hrm.performans.mine') }}" class="btn ghost">Geri</a>
            </div>
        </form>
    </div>
@endsection
