<?php

namespace Modules\Projects\Http\Controllers;

use App\Core\Memberships\Models\Membership;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\Projects\Models\ProjectTask;
use Modules\Projects\Support\ProjectsAccess;

/**
 * Üstteki genel arama: projeler, görevler, raporlar ve (yöneticiye) kullanıcılar.
 * Yalnızca kullanıcının görebildiği projelerdeki kayıtlar döner; yetkisiz kayıt hiçbir koşulda listelenmez.
 */
class QuickSearchController
{
    private const REPORTS = ['Kişi bazlı iş yükü', 'Haftalık tamamlanan görevler', 'Açık görevlerin önceliği', 'Proje ilerlemesi'];

    public function __construct(private ProjectsAccess $access) {}

    public function __invoke(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2 || mb_strlen($q) > 80) {
            return response()->json(['results' => []]);
        }

        $op = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
        $out = [];

        $projects = $this->access->visibleProjects()->where('name', $op, $like)->orderBy('name')->limit(5)->get(['id', 'name']);
        foreach ($projects as $p) {
            $out[] = ['group' => 'Proje', 'label' => $p->name, 'sub' => '', 'url' => route('projects.projects.open', $p->id)];
        }

        $projectIds = $this->access->visibleProjects()->pluck('id');
        $tasks = ProjectTask::whereNull('archived_at')->whereIn('project_id', $projectIds)->where('title', $op, $like)
            ->with('project:id,name')->orderByRaw('completed_at is not null')->orderByDesc('id')->limit(8)->get(['id', 'title', 'project_id', 'completed_at']);
        foreach ($tasks as $t) {
            $out[] = ['group' => 'Görev', 'label' => $t->title, 'sub' => $t->project?->name ?? '', 'url' => route('projects.tasks.show', $t->id)];
        }

        foreach (self::REPORTS as $title) {
            if (mb_stripos($title, $q) !== false) {
                $out[] = ['group' => 'Rapor', 'label' => $title, 'sub' => 'Raporlar', 'url' => route('projects.reports')];
            }
        }

        if (Gate::forUser($request->user('web'))->allows('members.view')) {
            $members = Membership::with('user:id,name,email')
                ->whereHas('user', fn ($u) => $u->where('name', $op, $like)->orWhere('email', $op, $like))
                ->limit(5)->get();
            foreach ($members as $m) {
                $out[] = ['group' => 'Kullanıcı', 'label' => $m->user->name, 'sub' => $m->user->email, 'url' => route('members.index')];
            }
        }

        return response()->json(['results' => $out]);
    }
}
