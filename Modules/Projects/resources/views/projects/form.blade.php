@extends('projects::layout')

@section('title', $project->exists ? 'Projeyi Düzenle' : 'Yeni Proje')

@section('projects')
    <div class="head"><h1>{{ $project->exists ? 'Projeyi Düzenle' : 'Yeni Proje' }}</h1>
        @if ($project->exists)<a class="btn ghost" href="{{ route('projects.projects.show', $project->id) }}">Proje Bilgisine Dön</a>@endif
    </div>

    @if ($errors->any())
        <div class="alert" style="background:#fbe7e5;color:var(--danger);">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="card" style="max-width: 760px;">
        <h2>Proje Bilgileri</h2>
        <form method="POST" action="{{ $project->exists ? route('projects.projects.update', $project->id) : route('projects.projects.store') }}">
            @csrf
            @if ($project->exists) @method('PUT') @endif
            <label>Proje adı<br><input type="text" name="name" value="{{ old('name', $project->name) }}" required maxlength="160" style="width:100%;"></label>
            <label>Açıklama<br><textarea name="description" rows="4" maxlength="5000" style="width:100%;">{{ old('description', $project->description) }}</textarea></label>
            <label>Durum<br>
                <select name="status">@foreach (\Modules\Projects\Models\Project::STATUS_LABELS as $k => $l)<option value="{{ $k }}" @selected(old('status', $project->status) === $k)>{{ $l }}</option>@endforeach</select>
            </label>
            <label>Proje yöneticisi<br>
                <select name="manager_membership_id">
                    <option value="">Ben</option>
                    @foreach ($managers as $m)<option value="{{ $m->id }}" @selected((int) old('manager_membership_id', $project->manager_membership_id) === $m->id)>{{ $m->user->name }}</option>@endforeach
                </select>
            </label>
            <label>Başlangıç tarihi<br><input type="date" name="start_date" value="{{ old('start_date', $project->start_date?->format('Y-m-d')) }}"></label>
            <label>Bitiş tarihi<br><input type="date" name="end_date" value="{{ old('end_date', $project->end_date?->format('Y-m-d')) }}"></label>
            <div style="margin-top:10px;"><div class="muted" style="font-size:13px;margin-bottom:6px;">Renk</div>
                <div class="pj-colors">
                    @foreach (\Modules\Projects\Models\Project::COLORS as $c)
                        <label><input type="radio" name="color" value="{{ $c }}" @checked(old('color', $project->color) === $c)><span style="background: {{ $c }}"></span></label>
                    @endforeach
                </div>
            </div>
            <div class="pj-actions">
                <button type="submit" class="btn accent" style="min-width:110px;">Kaydet</button>
                <a class="btn ghost" style="min-width:110px;" href="{{ $project->exists ? route('projects.projects.show', $project->id) : route('projects.projects.index') }}">Vazgeç</a>
            </div>
        </form>
    </div>

    @if ($project->exists)
        <div class="card" style="max-width: 980px;">
            <h2>Panolar</h2>
            @foreach ($project->boards as $b)
                <div class="pj-inline" style="margin-bottom:8px;">
                    <form method="POST" action="{{ route('projects.boards.update', $b->id) }}" class="pj-inline" style="display:flex;">@csrf @method('PUT')
                        <input type="text" name="name" value="{{ $b->name }}" required maxlength="120">
                        <button class="btn small" type="submit">Adı Kaydet</button>
                    </form>
                    <a class="btn ghost small" href="{{ route('projects.boards.show', [$project->id, $b->id]) }}">Panoyu Aç</a>
                    @if ($project->boards->count() > 1)
                        <form method="POST" action="{{ route('projects.boards.destroy', $b->id) }}" onsubmit="return confirm('Pano ve üzerindeki tüm görevler silinecek. Emin misiniz?')">@csrf @method('DELETE')<button class="btn danger small" type="submit">Panoyu Sil</button></form>
                    @endif
                </div>
            @endforeach
            <form method="POST" action="{{ route('projects.boards.store', $project->id) }}" class="pj-inline" style="display:flex;margin-top:12px;">@csrf
                <input type="text" name="name" placeholder="Yeni pano adı" required maxlength="120"><button class="btn small" type="submit">Pano Ekle</button>
            </form>
        </div>

        <div class="card" style="max-width: 980px;">
            <h2>Sütunlar</h2>
            @foreach ($project->boards as $b)
                @php($cols = $b->columns->where('is_active', true)->sortBy('position')->values())
                <h3 style="margin:14px 0 8px;font-size:15px;">{{ $b->name }}</h3>
                <table>
                    <thead><tr><th>Sütun</th><th>Görev sınırı</th><th>Görev</th><th>Sıra</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($cols as $c)
                        <tr>
                            <td colspan="2">
                                <form method="POST" action="{{ route('projects.columns.update', $c->id) }}" class="pj-inline" style="display:flex;">@csrf @method('PUT')
                                    <input type="text" name="name" value="{{ $c->name }}" required maxlength="80" style="min-width:180px;">
                                    <input type="number" name="wip_limit" value="{{ $c->wip_limit }}" min="1" max="999" placeholder="Sınırsız" style="width:110px;" title="Görev sınırı (boş = sınırsız)">
                                    <button class="btn small" type="submit">Kaydet</button>
                                </form>
                            </td>
                            <td>{{ $taskCounts[$c->id] ?? 0 }}</td>
                            <td>
                                <div class="pj-inline" style="flex-wrap:nowrap;">
                                    <form method="POST" action="{{ route('projects.columns.shift', $c->id) }}">@csrf<input type="hidden" name="dir" value="left"><button class="btn ghost small" type="submit" @disabled($loop->first) title="Sola">←</button></form>
                                    <form method="POST" action="{{ route('projects.columns.shift', $c->id) }}">@csrf<input type="hidden" name="dir" value="right"><button class="btn ghost small" type="submit" @disabled($loop->last) title="Sağa">→</button></form>
                                </div>
                            </td>
                            <td>
                                @if ($cols->count() > 1)
                                    <form method="POST" action="{{ route('projects.columns.destroy', $c->id) }}" class="pj-inline" style="display:flex;" onsubmit="return confirm('Sütun silinsin mi? İçindeki görevler seçtiğiniz sütuna taşınır.')">@csrf @method('DELETE')
                                        @if (($taskCounts[$c->id] ?? 0) > 0)
                                            <select name="move_to" required title="Görevler şuraya taşınsın">@foreach ($cols->where('id', '!=', $c->id) as $o)<option value="{{ $o->id }}">{{ $o->name }} sütununa taşı</option>@endforeach</select>
                                        @endif
                                        <button class="btn danger small" type="submit">Sil</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <form method="POST" action="{{ route('projects.columns.store', $b->id) }}" class="pj-inline" style="display:flex;margin-top:10px;">@csrf
                    <input type="text" name="name" placeholder="Yeni sütun adı" required maxlength="80">
                    <input type="number" name="wip_limit" placeholder="Görev sınırı (isteğe bağlı)" min="1" max="999" style="width:200px;">
                    <button class="btn small" type="submit">Sütun Ekle</button>
                </form>
            @endforeach
        </div>

        <div class="card" style="max-width: 980px;">
            <h2>Ekip</h2>
            <table>
                <thead><tr><th>Üye</th><th>Rol</th><th>Açık görev</th><th></th></tr></thead>
                <tbody>
                @foreach ($project->members as $m)
                    <tr>
                        <td>{{ $m->membership?->user?->name ?? '—' }}</td>
                        <td>
                            <form method="POST" action="{{ route('projects.members.update', [$project->id, $m->id]) }}" class="pj-inline" style="display:flex;">@csrf @method('PUT')
                                <select name="role" onchange="this.form.submit()">@foreach (\Modules\Projects\Models\ProjectMember::ROLE_LABELS as $k => $l)<option value="{{ $k }}" @selected($m->role === $k)>{{ $l }}</option>@endforeach</select>
                            </form>
                        </td>
                        <td>{{ $byAssignee[$m->membership_id] ?? 0 }}</td>
                        <td><form method="POST" action="{{ route('projects.members.destroy', [$project->id, $m->id]) }}" onsubmit="return confirm('Üye projeden çıkarılsın mı? Görevlerinin ataması boşalır.')">@csrf @method('DELETE')<button class="btn danger small" type="submit">Çıkar</button></form></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <form method="POST" action="{{ route('projects.members.store', $project->id) }}" class="pj-inline" style="display:flex;margin-top:14px;">@csrf
                <select name="membership_id" required>
                    <option value="">Üye seç…</option>
                    @foreach ($candidates as $c)<option value="{{ $c->id }}">{{ $c->user->name }}</option>@endforeach
                </select>
                <select name="role">@foreach (\Modules\Projects\Models\ProjectMember::ROLE_LABELS as $k => $l)<option value="{{ $k }}" @selected($k === 'member')>{{ $l }}</option>@endforeach</select>
                <button class="btn small" type="submit">Ekle</button>
            </form>
            @if ($candidates->isEmpty())<p class="muted" style="font-size:13px;margin:8px 0 0;">Eklenebilecek başka kullanıcı yok. Kullanıcılar sayfasından Projects erişimi verilen kişiler burada görünür.</p>@endif
        </div>

        <div class="card" style="max-width: 980px;">
            <h2>Projeyi Sil</h2>
            <p class="muted">Proje, panoları, görevleri ve yorumlarıyla birlikte kalıcı olarak silinir. Silmek yerine arşivleyebilirsiniz.</p>
            <form method="POST" action="{{ route('projects.projects.destroy', $project->id) }}" onsubmit="return confirm('Proje ve tüm görevleri kalıcı olarak silinecek. Emin misiniz?')">@csrf @method('DELETE')<button class="btn danger" type="submit">Projeyi Sil</button></form>
        </div>
    @endif
@endsection
