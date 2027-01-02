@extends('crm::layout')

@section('title', 'Ana Sayfa')

@section('crm')
    <div class="head">
        <h1>Ana Sayfa</h1>
        <div style="display:flex;gap:10px;flex-wrap:wrap;">
            <a class="btn" href="{{ route('crm.contacts.create') }}">Yeni Kişi</a>
            <a class="btn accent" href="{{ route('crm.companies.create') }}">Yeni Şirket</a>
        </div>
    </div>
    <div class="cr-stats">
        <div class="cr-stat"><b>{{ $stats['companies'] }}</b><span>Şirket</span></div>
        <div class="cr-stat"><b>{{ $stats['contacts'] }}</b><span>Kişi</span></div>
        <div class="cr-stat"><b>{{ $stats['leads'] }}</b><span>Açık potansiyel</span></div>
        <div class="cr-stat"><b>{{ $stats['open'] }}</b><span>Açık fırsat</span></div>
        <div class="cr-stat"><b>{{ number_format($openAmount, 0, ',', '.') }}</b><span>Açık fırsat tutarı (₺)</span></div>
        <div class="cr-stat"><b>{{ $stats['won'] }}</b><span>Kazanılan fırsat</span></div>
        <div class="cr-stat"><b>{{ $stats['lost'] }}</b><span>Kaybedilen fırsat</span></div>
        <div class="cr-stat"><b>{{ $myTaskCount }}</b><span>Açık görevlerim</span></div>
        <div class="cr-stat"><b @if ($myOverdue) style="color:var(--danger);" @endif>{{ $myOverdue }}</b><span>Geciken görevlerim</span></div>
    </div>
    <div class="card">
        <h2>Görevlerim</h2>
        @forelse ($myTasks as $t)
            <div style="padding:8px 0;border-bottom:1px solid #f0f0f5;display:flex;gap:10px;flex-wrap:wrap;">
                <a class="cr-name" href="{{ route('crm.tasks.show', $t->id) }}" style="flex:1 1 220px;">{{ $t->title }}</a>
                <span class="cr-pill">{{ $t->statusLabel() }}</span>
                <span class="muted" style="font-size:13px;@if ($t->isOverdue()) color:var(--danger); @endif">{{ $t->due_at?->timezone('Europe/Istanbul')->format('d.m.Y H:i') ?: 'Tarihsiz' }}</span>
            </div>
        @empty
            <div class="cr-empty">Açık göreviniz yok.</div>
        @endforelse
    </div>
    <div class="card">
        <h2>Son Eklenen Şirketler</h2>
        @forelse ($recentCompanies as $c)
            <div style="padding:8px 0;border-bottom:1px solid #f0f0f5;display:flex;gap:10px;flex-wrap:wrap;">
                <a class="cr-name" href="{{ route('crm.companies.show', $c->id) }}" style="flex:1 1 220px;">{{ $c->name }}</a>
                <span class="muted" style="font-size:13px;">{{ $c->city }}</span>
                <span class="muted" style="font-size:13px;">{{ $c->created_at->timezone('Europe/Istanbul')->format('d.m.Y') }}</span>
            </div>
        @empty
            <div class="cr-empty">Henüz şirket yok.</div>
        @endforelse
    </div>
    <div class="card">
        <h2>Son Eklenen Kişiler</h2>
        @forelse ($recentContacts as $c)
            <div style="padding:8px 0;border-bottom:1px solid #f0f0f5;display:flex;gap:10px;flex-wrap:wrap;">
                <a class="cr-name" href="{{ route('crm.contacts.show', $c->id) }}" style="flex:1 1 220px;">{{ $c->fullName() }}</a>
                <span class="muted" style="font-size:13px;">{{ $c->company?->name }}</span>
                <span class="muted" style="font-size:13px;">{{ $c->created_at->timezone('Europe/Istanbul')->format('d.m.Y') }}</span>
            </div>
        @empty
            <div class="cr-empty">Henüz kişi yok.</div>
        @endforelse
    </div>
@endsection
