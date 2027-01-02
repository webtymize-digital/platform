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
    <div class="cr-cols">
        <div class="card">
            <h2>Yaklaşan görevlerim <span class="muted" style="font-size:12px;font-weight:400;">7 gün</span></h2>
            @forelse ($upcomingTasks as $t)
                <div style="padding:8px 0;border-bottom:1px solid #f0f0f5;display:flex;gap:10px;flex-wrap:wrap;">
                    <a class="cr-name" href="{{ route('crm.tasks.show', $t->id) }}" style="flex:1 1 180px;">{{ $t->title }}</a>
                    <span class="muted" style="font-size:13px;">{{ $t->due_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</span>
                </div>
            @empty
                <div class="cr-empty">Yaklaşan göreviniz yok.</div>
            @endforelse
        </div>
        <div class="card">
            <h2>Geciken görevlerim</h2>
            @forelse ($overdueTasks as $t)
                <div style="padding:8px 0;border-bottom:1px solid #f0f0f5;display:flex;gap:10px;flex-wrap:wrap;">
                    <a class="cr-name" href="{{ route('crm.tasks.show', $t->id) }}" style="flex:1 1 180px;">{{ $t->title }}</a>
                    <span style="font-size:13px;color:var(--danger);">{{ $t->due_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</span>
                </div>
            @empty
                <div class="cr-empty">Geciken göreviniz yok.</div>
            @endforelse
        </div>
    </div>
    <div class="cr-cols">
        <div class="card">
            <h2>Aşamalara göre fırsatlar @if ($stageChart['pipeline'])<span class="muted" style="font-size:12px;font-weight:400;">{{ $stageChart['pipeline'] }}</span>@endif</h2>
            @forelse ($stageChart['rows'] as $r)
                <div style="margin:8px 0;">
                    <div style="display:flex;justify-content:space-between;font-size:13px;"><span>{{ $r['name'] }}</span><b>{{ $r['n'] }}</b></div>
                    <div style="background:#ececf3;border-radius:6px;height:10px;overflow:hidden;"><div style="height:10px;width:{{ round($r['n'] / $stageChart['max'] * 100) }}%;background:{{ $r['kind'] === 'won' ? 'var(--ok)' : ($r['kind'] === 'lost' ? 'var(--danger)' : 'var(--primary)') }};"></div></div>
                </div>
            @empty
                <div class="cr-empty">Henüz satış hattı yok.</div>
            @endforelse
        </div>
        <div class="card">
            <h2>Son aktiviteler</h2>
            @forelse ($recentActivities as $a)
                <div style="padding:8px 0;border-bottom:1px solid #f0f0f5;font-size:14px;">
                    <span class="cr-pill">{{ $a->typeLabel() }}</span> {{ $a->subject }}
                    <div class="muted" style="font-size:12px;">{{ $a->occurred_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }} · {{ $a->author?->user?->name }}</div>
                </div>
            @empty
                <div class="cr-empty">Henüz aktivite yok.</div>
            @endforelse
        </div>
    </div>
    @if ($announcements->isNotEmpty())
        <div class="card">
            <h2>Son Duyurular <a href="{{ route('crm.announcements.index') }}" style="font-size:13px;font-weight:400;">Tümü</a></h2>
            @foreach ($announcements as $a)
                <div style="padding:8px 0;border-bottom:1px solid #f0f0f5;display:flex;gap:10px;flex-wrap:wrap;">
                    <a class="cr-name" href="{{ route('crm.announcements.show', $a->id) }}" style="flex:1 1 220px;">{{ $a->title }}</a>
                    <span class="muted" style="font-size:13px;">{{ $a->publish_at->timezone('Europe/Istanbul')->format('d.m.Y') }}</span>
                </div>
            @endforeach
        </div>
    @endif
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
