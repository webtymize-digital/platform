@extends('projects::layout')

@section('title', 'Görevlerim')

@section('projects')
    <div class="head"><h1>Görevlerim</h1></div>
    <div class="card" style="padding: 8px 22px;">
        <table>
            <thead><tr><th>Görev</th><th>Proje</th><th>Sütun</th><th>Öncelik</th><th>Bitiş</th></tr></thead>
            <tbody>
            @forelse ($tasks as $t)
                <tr>
                    <td><a href="{{ route('projects.boards.show', [$t->project_id, $t->board_id, 'gorev' => $t->id]) }}">{{ $t->title }}</a></td>
                    <td>{{ $t->project->name }}</td>
                    <td>{{ $t->column->name }}</td>
                    <td><span class="pj-pill p-{{ $t->priority }}">{{ \Modules\Projects\Models\Project::PRIORITY_LABELS[$t->priority] ?? $t->priority }}</span></td>
                    <td>@if ($t->due_date)<span class="{{ $t->isOverdue() ? 'pj-pill late' : '' }}">{{ $t->due_date->format('d.m.Y') }}</span>@else — @endif</td>
                </tr>
            @empty
                <tr><td colspan="5">Size atanmış görev yok.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
