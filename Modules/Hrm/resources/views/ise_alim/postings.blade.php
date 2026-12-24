@extends('hrm::layout')

@section('title', 'İş ilanları')

@section('hrm')
    <div class="head">
        <h1>İş ilanları</h1>
        @if ($canCreate)<a href="{{ route('hrm.ise_alim.postings.create') }}" class="btn accent">İlan oluştur</a>@endif
    </div>
    @include('hrm::ise_alim.tabs')

    <div class="card" style="padding: 8px 22px;">
        <form method="GET" action="{{ route('hrm.ise_alim.postings.index') }}" style="margin: 10px 0;">
            <select name="durum" onchange="this.form.submit()">
                <option value="all" @selected($status === 'all')>Tüm durumlar</option>
                @foreach (\Modules\Hrm\Models\HrmJobPosting::STATUS_LABELS as $k => $l)<option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>@endforeach
            </select>
        </form>
        @if ($postings->isEmpty())
            <p class="muted" style="padding: 14px 0;">İlan yok.</p>
        @else
            <table>
                <thead><tr><th>İlan</th><th>Departman</th><th>İlan tarihi</th><th>Son başvuru</th><th>Başvuru</th><th>Durum</th><th></th></tr></thead>
                <tbody>
                    @foreach ($postings as $p)
                        <tr>
                            <td><strong>{{ $p->title }}</strong>@if ($p->position)<br><span class="muted" style="font-size: 12px;">{{ $p->position->name }}</span>@endif</td>
                            <td>{{ $p->department?->name }}</td>
                            <td>{{ $p->posted_at?->format('d.m.Y') }}</td>
                            <td>{{ $p->deadline?->format('d.m.Y') }}@if ($p->status === 'open' && $p->isExpired()) <span class="pill disabled">Süresi geçti</span>@endif</td>
                            <td><a href="{{ route('hrm.ise_alim.index', ['ilan' => $p->id]) }}">{{ $p->open_count }} süren / {{ $p->total_count }}</a></td>
                            <td><span class="pill {{ $p->status === 'open' ? 'active' : 'role' }}">{{ \Modules\Hrm\Models\HrmJobPosting::STATUS_LABELS[$p->status] }}</span></td>
                            <td style="white-space: nowrap;">
                                @if ($canUpdate)
                                    <a href="{{ route('hrm.ise_alim.postings.edit', ['id' => $p->id]) }}" class="btn small ghost">Düzenle</a>
                                    @foreach (['open' => 'Yayınla', 'paused' => 'Durdur', 'closed' => 'Kapat'] as $to => $label)
                                        @if ($p->status !== $to)
                                            <form method="POST" action="{{ route('hrm.ise_alim.postings.status', ['id' => $p->id]) }}" class="inline">@csrf @method('PUT')<input type="hidden" name="status" value="{{ $to }}"><button type="submit" class="btn small ghost">{{ $label }}</button></form>
                                        @endif
                                    @endforeach
                                @endif
                                @if ($canDelete && $p->total_count === 0)
                                    <form method="POST" action="{{ route('hrm.ise_alim.postings.destroy', ['id' => $p->id]) }}" class="inline" onsubmit="return confirm('İlan silinsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div style="padding: 10px 0;">{{ $postings->links() }}</div>
        @endif
    </div>
@endsection
