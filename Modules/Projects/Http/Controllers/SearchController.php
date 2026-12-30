<?php

namespace Modules\Projects\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectSavedFilter;
use Modules\Projects\Models\ProjectTask;
use Modules\Projects\Support\ProjectsAccess;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Görev arama ve filtreleme (yalnızca kullanıcının görebildiği projeler), kayıtlı filtreler ve CSV dışa aktarma. */
class SearchController
{
    public const PARAMS = ['q', 'proje', 'kisi', 'oncelik', 'durum', 'etiket', 'bas', 'bit'];
    public const STATUSES = ['acik' => 'Açık', 'geciken' => 'Geciken', 'bitti' => 'Tamamlanan', 'hepsi' => 'Hepsi'];

    public function __construct(private ProjectsAccess $access) {}

    public function index(Request $request): View|StreamedResponse
    {
        $params = $this->cleanParams($request->query());
        $projects = $this->access->visibleProjects()->orderBy('name')->get(['id', 'name']);
        $query = $this->query($params, $projects->pluck('id')->all());

        if ($request->boolean('csv')) {
            return $this->csv($query);
        }

        $mid = (int) $this->access->membershipId();

        return view('projects::search', [
            'params' => $params,
            'tasks' => (clone $query)->with(['project:id,name,color', 'column:id,name', 'assignee.user:id,name'])
                ->orderByRaw('completed_at is not null')->orderByRaw('due_date is null')->orderBy('due_date')->orderByDesc('id')
                ->paginate(40)->withQueryString(),
            'projects' => $projects,
            'people' => $this->access->assignableMemberships(),
            'saved' => ProjectSavedFilter::where('membership_id', $mid)->orderBy('name')->get(),
            'priorities' => Project::PRIORITY_LABELS,
            'statuses' => self::STATUSES,
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        $mid = (int) $this->access->membershipId();
        abort_if($mid === 0, 403);
        if (ProjectSavedFilter::where('membership_id', $mid)->count() >= 20) {
            return back()->withErrors(['name' => 'En fazla 20 filtre kaydedebilirsiniz.']);
        }
        ProjectSavedFilter::create(['membership_id' => $mid, 'name' => $data['name'], 'params' => $this->cleanParams($request->input('f', []))]);

        return redirect()->route('projects.search', $this->cleanParams($request->input('f', [])))->with('status', 'Filtre kaydedildi.');
    }

    public function destroy(int $filter): RedirectResponse
    {
        $row = ProjectSavedFilter::where('membership_id', (int) $this->access->membershipId())->findOrFail($filter);
        $row->delete();

        return redirect()->route('projects.search')->with('status', 'Filtre silindi.');
    }

    /** Yalnızca bilinen parametreleri, boş olmayanları ve düz metin olanları al. */
    private function cleanParams(array $input): array
    {
        $out = [];
        foreach (self::PARAMS as $key) {
            $v = $input[$key] ?? null;
            if (is_string($v) && trim($v) !== '') {
                $out[$key] = mb_substr(trim($v), 0, 120);
            }
        }

        return $out;
    }

    private function query(array $p, array $projectIds): Builder
    {
        $q = ProjectTask::query()->whereNull('archived_at')->whereIn('project_id', $projectIds);

        if (isset($p['q'])) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $p['q']).'%';
            $op = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $q->where(fn ($w) => $w->where('title', $op, $like)->orWhere('description', $op, $like));
        }
        if (isset($p['proje']) && ctype_digit($p['proje'])) {
            $q->where('project_id', (int) $p['proje']);
        }
        if (isset($p['kisi'])) {
            if ($p['kisi'] === 'ben') {
                $q->where('assignee_membership_id', $this->access->membershipId());
            } elseif ($p['kisi'] === 'yok') {
                $q->whereNull('assignee_membership_id');
            } elseif (ctype_digit($p['kisi'])) {
                $q->where('assignee_membership_id', (int) $p['kisi']);
            }
        }
        if (isset($p['oncelik']) && array_key_exists($p['oncelik'], Project::PRIORITY_LABELS)) {
            $q->where('priority', $p['oncelik']);
        }
        $status = $p['durum'] ?? 'acik';
        match ($status) {
            'bitti' => $q->whereNotNull('completed_at'),
            'geciken' => $q->whereNull('completed_at')->whereDate('due_date', '<', today()->toDateString()),
            'hepsi' => null,
            default => $q->whereNull('completed_at'),
        };
        if (isset($p['etiket'])) {
            $q->whereJsonContains('labels', $p['etiket']);
        }
        foreach (['bas' => '>=', 'bit' => '<='] as $key => $op) {
            if (isset($p[$key]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $p[$key])) {
                $q->whereDate('due_date', $op, $p[$key]);
            }
        }

        return $q;
    }

    private function csv(Builder $query): StreamedResponse
    {
        $rows = (clone $query)->with(['project:id,name', 'column:id,name', 'assignee.user:id,name'])->orderBy('project_id')->orderBy('id')->limit(5000)->get();
        // Excel'de formül gibi çalışmasın: = + - @ ile başlayan hücrelerin başına ' konur
        $safe = fn ($v) => is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$v : $v;

        return response()->streamDownload(function () use ($rows, $safe) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Proje', 'Görev', 'Sütun', 'Sorumlu', 'Öncelik', 'Teslim', 'Durum', 'Etiketler'], ';');
            foreach ($rows as $t) {
                fputcsv($out, array_map($safe, [
                    $t->project->name, $t->title, $t->column?->name, $t->assignee?->user?->name ?? $t->legacy_assignee,
                    Project::PRIORITY_LABELS[$t->priority] ?? $t->priority, $t->due_date?->format('d.m.Y'),
                    $t->completed_at ? 'Tamamlandı' : ($t->isOverdue() ? 'Gecikti' : 'Açık'), implode(', ', $t->labels ?? []),
                ]), ';');
            }
            fclose($out);
        }, 'gorevler-'.today()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
