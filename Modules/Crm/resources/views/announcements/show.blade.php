@extends('crm::layout')

@section('title', $a->title)

@section('crm')
    <div class="head">
        <h1>{{ $a->title }}</h1>
        <div style="display:flex;gap:8px;">
            <a class="btn ghost" href="{{ route('crm.announcements.index') }}">Tüm duyurular</a>
            @if ($isAdmin)<a class="btn ghost" href="{{ route('crm.announcements.edit', $a->id) }}">Düzenle</a>@endif
        </div>
    </div>
    <div class="card">
        <p class="muted" style="font-size:13px;">{{ $a->publish_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}@if ($a->author?->user) · {{ $a->author->user->name }}@endif
            @if ($a->state() !== 'live')· <b>{{ $a->state() === 'scheduled' ? 'Zamanlanmış (henüz yayında değil)' : 'Süresi doldu' }}</b>@endif</p>
        @if ($a->image_file_id)<img src="{{ route('crm.announcements.image', $a->id) }}" alt="" style="max-width:100%;border-radius:8px;margin-bottom:12px;">@endif
        <div style="white-space:pre-wrap;">{{ $a->body }}</div>
    </div>
@endsection
