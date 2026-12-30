@extends('projects::layout')

@section('title', $project->name)

@section('projects')
    @php($defaultBoard = $project->boards->firstWhere('is_default', true) ?? $project->boards->first())
    <div class="head">
        <h1 class="page-sub">{{ $project->name }}</h1>
        <div class="pj-inline">
            @if ($defaultBoard)<a class="btn accent" href="{{ route('projects.boards.show', [$project->id, $defaultBoard->id]) }}">Panoyu Aç</a>@endif
            @if ($canManage)
                <a class="btn ghost" href="{{ route('projects.projects.edit', $project->id) }}">Düzenle</a>
                <a class="btn ghost" href="{{ route('projects.automations.index', $project->id) }}">Otomasyon</a>
                @if ($project->isArchived())
                    <form method="POST" action="{{ route('projects.projects.restore', $project->id) }}" style="display:inline;">@csrf<button class="btn ghost" type="submit">Arşivden Çıkar</button></form>
                @else
                    <form method="POST" action="{{ route('projects.projects.archive', $project->id) }}" style="display:inline;" onsubmit="return confirm('Proje arşive taşınsın mı?')">@csrf<button class="btn ghost" type="submit">Arşivle</button></form>
                @endif
            @endif
        </div>
    </div>

    <div class="pj-stats">
        <div class="pj-stat"><b>%{{ $stats['percent'] }}</b><span>Tamamlanma</span></div>
        <div class="pj-stat"><b>{{ $stats['open'] }}</b><span>Açık görev</span></div>
        <div class="pj-stat"><b>{{ $stats['done'] }}</b><span>Tamamlanan</span></div>
        <div class="pj-stat {{ $stats['overdue'] ? 'warn' : '' }}"><b>{{ $stats['overdue'] }}</b><span>Geciken</span></div>
        <div class="pj-stat"><b>{{ $stats['unassigned'] }}</b><span>Atanmamış</span></div>
    </div>

    <div class="card">
        <h2>Proje Bilgisi</h2>
        <table><tbody>
            <tr><td class="muted" style="width:200px;">Durum</td><td><span class="pj-pill">{{ $project->statusLabel() }}</span> @if ($project->isArchived())<span class="pj-pill">Arşivde</span>@endif</td></tr>
            <tr><td class="muted">Öncelik</td><td><span class="pj-pill p-{{ $project->priority }}">{{ $project->priorityLabel() }}</span></td></tr>
            <tr><td class="muted">Proje yöneticisi</td><td>{{ $project->manager?->user?->name ?? '—' }}</td></tr>
            <tr><td class="muted">Tarihler</td><td>{{ $project->start_date?->format('d.m.Y') ?? '—' }} → {{ $project->end_date?->format('d.m.Y') ?? '—' }}</td></tr>
            @if ($project->description)<tr><td class="muted">Açıklama</td><td style="white-space:pre-line;">{{ $project->description }}</td></tr>@endif
        </tbody></table>
    </div>

    <div class="card">
        <h2>Panolar</h2>
        <div class="pj-inline" style="margin-bottom: 10px;">
            @foreach ($project->boards as $b)<a class="btn ghost small" href="{{ route('projects.boards.show', [$project->id, $b->id]) }}">{{ $b->name }}</a>@endforeach
        </div>
        @if ($canManage)
            <form method="POST" action="{{ route('projects.boards.store', $project->id) }}" class="pj-inline" style="display:flex;">@csrf
                <input type="text" name="name" placeholder="Yeni pano adı" required maxlength="120"><button class="btn small" type="submit">Pano Ekle</button>
            </form>
        @endif
    </div>

    <div class="card">
        <h2>Ekip</h2>
        <table>
            <thead><tr><th>Üye</th><th>Rol</th><th>Açık görev</th>@if ($canManage)<th></th>@endif</tr></thead>
            <tbody>
            @foreach ($project->members as $m)
                <tr>
                    <td>{{ $m->membership?->user?->name ?? '—' }}</td>
                    <td>
                        @if ($canManage)
                            <form method="POST" action="{{ route('projects.members.update', [$project->id, $m->id]) }}" class="pj-inline" style="display:flex;">@csrf @method('PUT')
                                <select name="role" onchange="this.form.submit()">@foreach (\Modules\Projects\Models\ProjectMember::ROLE_LABELS as $k => $l)<option value="{{ $k }}" @selected($m->role === $k)>{{ $l }}</option>@endforeach</select>
                            </form>
                        @else {{ $m->roleLabel() }} @endif
                    </td>
                    <td>{{ $byAssignee[$m->membership_id] ?? 0 }}</td>
                    @if ($canManage)
                        <td><form method="POST" action="{{ route('projects.members.destroy', [$project->id, $m->id]) }}" onsubmit="return confirm('Üye projeden çıkarılsın mı? Görevlerinin ataması boşalır.')">@csrf @method('DELETE')<button class="btn danger small" type="submit">Çıkar</button></form></td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
        @if ($canManage)
            <form method="POST" action="{{ route('projects.members.store', $project->id) }}" class="pj-inline" style="display:flex;margin-top:14px;">@csrf
                <select name="membership_id" required>
                    <option value="">Üye seç…</option>
                    @foreach ($candidates as $c)<option value="{{ $c->id }}">{{ $c->user->name }}</option>@endforeach
                </select>
                <select name="role">@foreach (\Modules\Projects\Models\ProjectMember::ROLE_LABELS as $k => $l)<option value="{{ $k }}" @selected($k === 'member')>{{ $l }}</option>@endforeach</select>
                <button class="btn small" type="submit">Ekle</button>
            </form>
            @if ($candidates->isEmpty())<p class="muted" style="font-size:13px;margin:8px 0 0;">Eklenebilecek başka kullanıcı yok. Kullanıcılar sayfasından Projects erişimi verilen kişiler burada görünür.</p>@endif
        @endif
    </div>

    <div class="card">
        <h2>Son Hareketler</h2>
        <ul class="pj-feed">
            @forelse ($activities as $a)<li>{{ $a->actor_name ?? 'Sistem' }} · {{ $a->summary }}<small>{{ $a->created_at?->format('d.m.Y H:i') }}</small></li>@empty<li class="muted">Henüz hareket yok.</li>@endforelse
        </ul>
    </div>

    @if ($canManage)
        <div class="card">
            <h2>Projeyi Sil</h2>
            <p class="muted">Proje, panoları, görevleri ve yorumlarıyla birlikte kalıcı olarak silinir. Silmek yerine arşivleyebilirsiniz.</p>
            <form method="POST" action="{{ route('projects.projects.destroy', $project->id) }}" onsubmit="return confirm('Proje ve tüm görevleri kalıcı olarak silinecek. Emin misiniz?')">@csrf @method('DELETE')<button class="btn danger" type="submit">Projeyi Sil</button></form>
        </div>
    @endif
@endsection
