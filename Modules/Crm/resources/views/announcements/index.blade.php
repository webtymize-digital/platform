@extends('crm::layout')

@section('title', 'Duyurular')

@section('crm')
    <div class="head">
        <h1>Duyurular</h1>
        @if ($isAdmin)<a class="btn accent" href="{{ route('crm.announcements.manage') }}">Duyuru Yönetimi</a>@endif
    </div>

    <div class="card" style="padding: 8px 22px;">
        @if ($list->isEmpty())
            <p class="muted" style="margin: 14px 0;">Şu an yayında duyuru yok.</p>
        @else
            @foreach ($list as $a)
                <div style="padding:12px 0;border-bottom:1px solid #f0f0f5;">
                    <a class="cr-name" href="{{ route('crm.announcements.show', $a->id) }}">{{ $a->title }}</a>
                    @unless (in_array($a->id, $read, true))<span class="cr-pill">Yeni</span>@endunless
                    <div class="muted" style="font-size:12px;">{{ $a->publish_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</div>
                </div>
            @endforeach
            <div style="margin:10px 0;">{{ $list->links() }}</div>
        @endif
    </div>
@endsection
