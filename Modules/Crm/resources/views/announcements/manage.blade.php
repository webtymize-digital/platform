@extends('crm::layout')

@section('title', 'Duyuru Yönetimi')

@section('crm')
    <div class="head">
        <h1>Duyuru Yönetimi</h1>
        <div style="display:flex;gap:8px;">
            <a class="btn ghost" href="{{ route('crm.announcements.index') }}">Duyurular</a>
            <a class="btn accent" href="{{ route('crm.announcements.create') }}">Yeni Duyuru</a>
        </div>
    </div>
    <div class="card" style="padding:0;overflow-x:auto;">
        @if ($list->isEmpty())
            <p class="muted" style="margin:14px 22px;">Henüz duyuru yok.</p>
        @else
            <table class="cr-table">
                <thead><tr><th>Başlık</th><th>Yayın</th><th>Durum</th><th>Okuyan</th><th></th></tr></thead>
                <tbody>
                @foreach ($list as $a)
                    <tr>
                        <td><a class="cr-name" href="{{ route('crm.announcements.show', $a->id) }}">{{ $a->title }}</a></td>
                        <td>{{ $a->publish_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</td>
                        <td>{{ ['scheduled' => 'Zamanlanmış', 'live' => 'Yayında', 'expired' => 'Süresi doldu'][$a->state()] }}</td>
                        <td>{{ $reads[$a->id] ?? 0 }} / {{ $audience }}</td>
                        <td style="white-space:nowrap;">
                            <a class="btn ghost small" href="{{ route('crm.announcements.edit', $a->id) }}">Düzenle</a>
                            <form method="POST" action="{{ route('crm.announcements.destroy', $a->id) }}" style="display:inline;" onsubmit="return confirm('Duyuru silinsin mi?')">@csrf @method('DELETE')<button class="btn small danger" type="submit">Sil</button></form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <div style="margin:10px 16px;">{{ $list->links() }}</div>
        @endif
    </div>
@endsection
