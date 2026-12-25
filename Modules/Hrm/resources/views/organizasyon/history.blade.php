@extends('hrm::layout')

@section('title', 'Organizasyon Değişiklik Geçmişi')

@section('hrm')
    <div class="head"><h1>Organizasyon</h1></div>
    @include('hrm::organizasyon.tabs')

    <div class="card" style="padding: 8px 22px;">
        @if ($logs->isEmpty())
            <p class="muted" style="margin: 14px 0;">Henüz değişiklik kaydı yok.</p>
        @else
            <table>
                <thead><tr><th>Tarih</th><th>Kullanıcı</th><th>Değişiklik</th></tr></thead>
                <tbody>
                    @foreach ($logs as $log)
                        <tr>
                            <td class="muted" style="white-space: nowrap;">{{ $log->created_at->format('d.m.Y H:i') }}</td>
                            <td>{{ $log->actor_name ?? 'Sistem' }}</td>
                            <td>
                                {{ $log->description }}
                                @php $d = $log->details ?? []; @endphp
                                @if (! empty($d['onceki']) || ! empty($d['yeni']))
                                    <details style="margin-top: 4px;">
                                        <summary class="muted" style="cursor: pointer; font-size: 13px;">Önceki / yeni değer</summary>
                                        <div style="font-size: 13px; margin-top: 4px;">
                                            @if (! empty($d['onceki']))<div><strong>Önceki:</strong> {{ collect($d['onceki'])->map(fn ($v, $k) => $k.': '.(is_bool($v) ? ($v ? 'evet' : 'hayır') : $v))->join(' · ') }}</div>@endif
                                            @if (! empty($d['yeni']))<div><strong>Yeni:</strong> {{ collect($d['yeni'])->map(fn ($v, $k) => $k.': '.(is_bool($v) ? ($v ? 'evet' : 'hayır') : $v))->join(' · ') }}</div>@endif
                                        </div>
                                    </details>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="pager">{{ $logs->links() }}</div>
        @endif
    </div>
@endsection
