@extends('core.app')

@section('title', 'İşlem Kayıtları · '.$organization->name)

@section('content')
    <div class="head">
        <h1>İşlem Kayıtları</h1>
        <form method="GET" action="{{ route('audit.index') }}">
            <select name="islem" onchange="this.form.submit()">
                <option value="">Tüm işlemler</option>
                @foreach ($actions as $key => $label)
                    <option value="{{ $key }}" @selected($action === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </form>
    </div>

    <div class="card" style="padding: 8px 22px;">
        @if ($logs->isEmpty())
            <p class="muted" style="padding: 14px 0; margin: 0;">Kayıt yok.</p>
        @else
            <table>
                <thead><tr><th>Tarih</th><th>Kişi</th><th>İşlem</th><th>Açıklama</th><th>IP</th></tr></thead>
                <tbody>
                    @foreach ($logs as $log)
                        <tr>
                            <td class="muted" style="white-space: nowrap;">{{ $log->created_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</td>
                            <td>{{ $log->actor_name ?? '—' }}</td>
                            <td><span class="pill role">{{ $log->actionLabel() }}</span></td>
                            <td>{{ $log->description }}</td>
                            <td class="muted">{{ $log->ip }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @if ($logs->hasPages())
        <div class="pager">
            @if (! $logs->onFirstPage())<a class="btn ghost small" href="{{ $logs->previousPageUrl() }}">← Önceki</a>@endif
            <span class="muted">Sayfa {{ $logs->currentPage() }} / {{ $logs->lastPage() }}</span>
            @if ($logs->hasMorePages())<a class="btn ghost small" href="{{ $logs->nextPageUrl() }}">Sonraki →</a>@endif
        </div>
    @endif
@endsection
