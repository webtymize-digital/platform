@extends('hrm::layout')

@section('title', $a->title)

@section('hrm')
    <div class="head">
        <h1>{{ $a->title }}</h1>
        @if ($canManage)<a href="{{ route('hrm.bildirim.edit', ['id' => $a->id]) }}" class="btn ghost">Düzenle</a>@endif
    </div>
    @include('hrm::bildirim.tabs')

    <div class="card">
        <p class="muted" style="font-size: 13px;">{{ $a->publish_at->format('d.m.Y H:i') }} · {{ $a->department?->name ?? 'Bütün personel' }}</p>
        @if ($a->image_file_id)
            <img src="{{ route('hrm.bildirim.image', ['id' => $a->id]) }}" alt="" style="max-width: 100%; border-radius: 8px; margin-bottom: 12px;">
        @endif
        <div style="white-space: pre-wrap;">{{ $a->body }}</div>
    </div>
@endsection
