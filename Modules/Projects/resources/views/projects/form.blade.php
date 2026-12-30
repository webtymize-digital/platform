@extends('projects::layout')

@section('title', $project->exists ? 'Projeyi Düzenle' : 'Yeni Proje')

@section('projects')
    <div class="head"><h1>{{ $project->exists ? 'Projeyi Düzenle' : 'Yeni Proje' }}</h1></div>

    @if ($errors->any())
        <div class="alert" style="background:#fbe7e5;color:var(--danger);">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="card" style="max-width: 760px;">
        <form method="POST" action="{{ $project->exists ? route('projects.projects.update', $project->id) : route('projects.projects.store') }}">
            @csrf
            @if ($project->exists) @method('PUT') @endif
            <label>Proje adı<br><input type="text" name="name" value="{{ old('name', $project->name) }}" required maxlength="160" style="width:100%;"></label>
            <label>Açıklama<br><textarea name="description" rows="4" maxlength="5000" style="width:100%;">{{ old('description', $project->description) }}</textarea></label>
            <label>Durum<br>
                <select name="status">@foreach (\Modules\Projects\Models\Project::STATUS_LABELS as $k => $l)<option value="{{ $k }}" @selected(old('status', $project->status) === $k)>{{ $l }}</option>@endforeach</select>
            </label>
            <label>Öncelik<br>
                <select name="priority">@foreach (\Modules\Projects\Models\Project::PRIORITY_LABELS as $k => $l)<option value="{{ $k }}" @selected(old('priority', $project->priority) === $k)>{{ $l }}</option>@endforeach</select>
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
            <button type="submit" class="btn accent">Kaydet</button>
            <a class="btn ghost" href="{{ $project->exists ? route('projects.projects.show', $project->id) : route('projects.projects.index') }}">Vazgeç</a>
        </form>
    </div>
@endsection
