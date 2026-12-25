@extends('hrm::layout')

@section('title', 'Değerlendirme')

@section('hrm')
    <div class="head"><h1>{{ $review->cycle->name }} – {{ $review->type === 'self' ? 'Öz Değerlendirme' : $review->employee->fullName() }}</h1></div>
    @include('hrm::performans.tabs')

    <div class="card" style="max-width: 760px;">
        <p class="muted">{{ \Modules\Hrm\Models\HrmReview::TYPES[$review->type] }}. Her maddeyi 1 (çok zayıf) ile 5 (çok iyi) arasında puanlayın.@if ($review->type !== 'self') Yorumlarınız değerlendirilen kişiye adınızla gösterilmez.@endif</p>
        <form method="POST" action="{{ route('hrm.performans.submit', ['id' => $review->id]) }}">
            @csrf
            @foreach ($items as $item)
                @php($a = $answers->get($item->id))
                <div style="border-bottom: 1px solid #eee; padding: 10px 0;">
                    <strong>{{ $item->title }}</strong>
                    <div style="display: flex; gap: 14px; margin: 6px 0;">
                        @foreach ([1, 2, 3, 4, 5] as $n)
                            <label style="display: flex; gap: 4px; align-items: center;"><input type="radio" name="scores[{{ $item->id }}]" value="{{ $n }}" @checked((int) old("scores.{$item->id}", $a?->score) === $n) @disabled($locked) required> {{ $n }}</label>
                        @endforeach
                    </div>
                    <input type="text" name="comments[{{ $item->id }}]" value="{{ old("comments.{$item->id}", $a?->comment) }}" maxlength="500" placeholder="Yorum (isteğe bağlı)" style="width: 100%;" @disabled($locked)>
                </div>
            @endforeach
            <label style="display: block; margin: 12px 0;">Genel yorum<br><textarea name="comment" rows="4" maxlength="5000" style="width: 100%;" @disabled($locked)>{{ old('comment', $review->comment) }}</textarea></label>
            @unless ($locked)<button type="submit" class="btn accent" onclick="return confirm('Gönderdikten sonra değiştiremezsiniz. Gönderilsin mi?')">Gönder</button>@endunless
            <a href="{{ route('hrm.performans.mine') }}" class="btn ghost">Geri</a>
        </form>
    </div>
@endsection
