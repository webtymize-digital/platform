@extends('hrm::layout')

@section('title', 'Duyuru yönetimi')

@section('hrm')
    <div class="head"><h1>Duyuru yönetimi</h1><a href="{{ route('hrm.bildirim.create') }}" class="btn accent">Yeni duyuru</a></div>
    @include('hrm::bildirim.tabs')

    <div class="card" style="padding: 8px 22px;">
        @if ($list->isEmpty())
            <p class="muted" style="margin: 14px 0;">Henüz duyuru yok.</p>
        @else
            <table>
                <thead><tr><th>Başlık</th><th>Hedef</th><th>Yayın</th><th>Durum</th><th>Okuyan</th><th></th></tr></thead>
                <tbody>
                    @foreach ($list as $a)
                        @php $st = $a->state(); @endphp
                        <tr>
                            <td>{{ $a->title }}</td>
                            <td>{{ $a->department?->name ?? 'Bütün personel' }}</td>
                            <td>{{ $a->publish_at->format('d.m.Y H:i') }}@if ($a->expires_at)<br><span class="muted" style="font-size: 12px;">Son: {{ $a->expires_at->format('d.m.Y H:i') }}</span>@endif</td>
                            <td><span class="pill {{ $st === 'live' ? 'active' : ($st === 'scheduled' ? 'role' : 'disabled') }}">{{ ['live' => 'Yayında', 'scheduled' => 'Zamanlanmış', 'expired' => 'Süresi doldu'][$st] }}</span></td>
                            <td>{{ $reads[$a->id] ?? 0 }}</td>
                            <td style="white-space: nowrap;">
                                @if ($canUpdate)<a href="{{ route('hrm.bildirim.edit', ['id' => $a->id]) }}" class="btn small ghost">Düzenle</a>@endif
                                @if ($canDelete)
                                    <form method="POST" action="{{ route('hrm.bildirim.destroy', ['id' => $a->id]) }}" class="inline" onsubmit="return confirm('Duyuru silinsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $list->links() }}
        @endif
    </div>
@endsection
