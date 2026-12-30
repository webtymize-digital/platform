@extends('admin.layout')

@section('title', 'İşlem Kayıtları')

@section('content')
    <div class="head">
        <h1>İşlem Kayıtları</h1>
        <form method="GET" action="{{ route('panel.audit.index') }}" style="display: flex; gap: 8px;">
            <select name="firma" onchange="this.form.submit()" style="width: auto;">
                <option value="">Tüm kayıtlar</option>
                <option value="panel" @selected($firma === 'panel')>Yalnızca panel işlemleri</option>
                @foreach ($organizations as $id => $name)
                    <option value="{{ $id }}" @selected($firma === (string) $id)>{{ $name }}</option>
                @endforeach
            </select>
            <select name="islem" onchange="this.form.submit()" style="width: auto;">
                <option value="">Tüm işlemler</option>
                @foreach ($actions as $key => $label)
                    <option value="{{ $key }}" @selected($action === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </form>
    </div>

    <div class="card" style="padding: 8px 22px;">
        @if ($logs->isEmpty())
            <p class="muted" style="padding: 14px 0;">Kayıt yok.</p>
        @else
            <table>
                <thead><tr><th>Tarih</th><th>Firma</th><th>Kişi</th><th>İşlem</th><th>Açıklama</th><th>IP</th></tr></thead>
                <tbody>
                    @foreach ($logs as $log)
                        <tr>
                            <td class="muted" style="white-space: nowrap;">{{ $log->created_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</td>
                            <td>{{ $log->organization_id ? ($organizations[$log->organization_id] ?? '#'.$log->organization_id) : 'Panel' }}</td>
                            <td>{{ $log->actor_name ?? '—' }} @if ($log->actor_type === 'admin')<span class="muted">(yönetici)</span>@endif</td>
                            <td>{{ $log->actionLabel() }}</td>
                            <td>{{ $log->description }}</td>
                            <td class="muted">{{ $log->ip }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @if ($logs->hasPages())
        <div class="pager" style="display: flex; align-items: center; gap: 12px;">
            @if (! $logs->onFirstPage())<a class="btn ghost" href="{{ $logs->previousPageUrl() }}">← Önceki</a>@endif
            <span class="muted">Sayfa {{ $logs->currentPage() }} / {{ $logs->lastPage() }}</span>
            @if ($logs->hasMorePages())<a class="btn ghost" href="{{ $logs->nextPageUrl() }}">Sonraki →</a>@endif
        </div>
    @endif
@endsection
