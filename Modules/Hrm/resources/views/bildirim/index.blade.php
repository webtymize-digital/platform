@extends('hrm::layout')

@section('title', 'Duyurular')

@section('hrm')
    <div class="head"><h1>Duyurular</h1></div>
    @include('hrm::bildirim.tabs')

    <div class="card" style="padding: 8px 22px;">
        @if ($list->isEmpty())
            <p class="muted" style="margin: 14px 0;">Şu an yayında duyuru yok.</p>
        @else
            <table>
                <tbody>
                    @foreach ($list as $a)
                        <tr>
                            <td>
                                <a href="{{ route('hrm.bildirim.show', ['id' => $a->id]) }}">{{ $a->title }}</a>
                                @unless (in_array($a->id, $read, true))<span class="pill role">Yeni</span>@endunless
                                <br><span class="muted" style="font-size: 12px;">{{ $a->publish_at->format('d.m.Y H:i') }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $list->links() }}
        @endif
    </div>
@endsection
