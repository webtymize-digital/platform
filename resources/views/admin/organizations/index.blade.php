@extends('admin.layout')

@section('title', 'Firmalar')

@section('content')
    <div class="head">
        <h1>Firmalar</h1>
        <div style="display: flex; gap: 10px;">
            <form method="GET" action="{{ route('panel.organizations.index') }}">
                <input type="search" name="ara" value="{{ $search }}" placeholder="Firma adı veya alt alan adı" style="width: 260px;">
            </form>
            <a href="{{ route('panel.organizations.create') }}" class="btn accent">+ Yeni Firma</a>
        </div>
    </div>

    <div class="card" style="padding: 8px 22px;">
        @if ($organizations->isEmpty())
            <p class="muted" style="padding: 18px 0;">{{ $search !== '' ? 'Aramayla eşleşen firma yok.' : 'Henüz firma yok.' }}</p>
        @else
            <table>
                <thead>
                    <tr><th>Firma</th><th>Adres</th><th>Durum</th><th>Üye / Kapasite</th><th>Oluşturulma</th></tr>
                </thead>
                <tbody>
                    @foreach ($organizations as $org)
                        <tr>
                            <td><a href="{{ route('panel.organizations.edit', $org) }}"><strong>{{ $org->name }}</strong></a></td>
                            <td class="muted">{{ $org->subdomain }}.{{ config('platform.domain') }}</td>
                            <td><span class="pill {{ $org->status }}">{{ $org->isActive() ? 'Aktif' : 'Askıda' }}</span></td>
                            <td>{{ $memberCounts[$org->id] ?? 0 }} / {{ $org->user_capacity }}</td>
                            <td class="muted">{{ $org->created_at?->format('d.m.Y') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
    @if ($organizations->hasPages())
        <div class="pager" style="display: flex; align-items: center; gap: 12px;">
            @if ($organizations->onFirstPage())
                <span class="btn ghost" style="opacity: .5;">← Önceki</span>
            @else
                <a class="btn ghost" href="{{ $organizations->previousPageUrl() }}">← Önceki</a>
            @endif
            <span class="muted">Sayfa {{ $organizations->currentPage() }} / {{ $organizations->lastPage() }}</span>
            @if ($organizations->hasMorePages())
                <a class="btn ghost" href="{{ $organizations->nextPageUrl() }}">Sonraki →</a>
            @else
                <span class="btn ghost" style="opacity: .5;">Sonraki →</span>
            @endif
        </div>
    @endif
@endsection
