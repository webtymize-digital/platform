@extends('core.app')

@section('title', 'Bildirimler')

@section('content')
    <div class="head">
        <h1>Bildirimler</h1>
        @if ($notifications->whereNull('read_at')->isNotEmpty())
            <form method="POST" action="{{ route('notifications.read-all') }}" class="inline">
                @csrf
                <button type="submit" class="btn ghost small">Tümünü Okundu İşaretle</button>
            </form>
        @endif
    </div>

    <div class="card" style="padding: 6px 0;">
        @forelse ($notifications as $n)
            <a href="{{ route('notifications.open', ['notification' => $n->id]) }}"
               style="display: block; padding: 14px 22px; text-decoration: none; color: inherit; border-bottom: 1px solid var(--line); {{ $n->read_at ? '' : 'background: rgba(242,98,40,.06);' }}">
                <div style="display: flex; justify-content: space-between; gap: 12px;">
                    <strong style="color: var(--primary);">@unless ($n->read_at)<span style="color: var(--accent);">● </span>@endunless{{ $n->data['title'] ?? 'Bildirim' }}</strong>
                    <span class="muted" style="font-size: 13px; white-space: nowrap;">{{ $n->created_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</span>
                </div>
                <div class="muted" style="margin-top: 4px; font-size: 14px;">{{ $n->data['body'] ?? '' }}</div>
            </a>
        @empty
            <p class="muted" style="padding: 14px 22px; margin: 0;">Bildiriminiz yok.</p>
        @endforelse
    </div>

    @if ($notifications->hasPages())
        <div class="pager">
            @if (! $notifications->onFirstPage())<a class="btn ghost small" href="{{ $notifications->previousPageUrl() }}">← Önceki</a>@endif
            <span class="muted">Sayfa {{ $notifications->currentPage() }} / {{ $notifications->lastPage() }}</span>
            @if ($notifications->hasMorePages())<a class="btn ghost small" href="{{ $notifications->nextPageUrl() }}">Sonraki →</a>@endif
        </div>
    @endif
@endsection
