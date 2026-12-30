<?php

namespace Modules\Projects\Support;

use App\Core\Memberships\Models\Membership;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\ProjectActivity;
use Modules\Projects\Models\ProjectBoard;
use Modules\Projects\Models\ProjectColumn;
use Modules\Projects\Models\ProjectComment;
use Modules\Projects\Models\ProjectMember;
use Modules\Projects\Models\ProjectSubtask;
use Modules\Projects\Models\ProjectTask;

/**
 * Kanboard aktarımı. Girdi: kanboard_export.py betiğinin ürettiği şifresiz JSON.
 * Aynı dosya tekrar yüklenirse kayıtlar kanboard_id ile tanınır, çift oluşmaz (yalnızca eksikler eklenir).
 * Ekler (dosyalar) aktarılmaz; yalnızca dosya adları görevde "Eski ekler" olarak saklanır.
 */
class KanboardImporter
{
    private const PRIORITY = [0 => 'low', 1 => 'normal', 2 => 'high', 3 => 'urgent'];
    private const ROLE = ['project-manager' => 'manager', 'project-member' => 'member', 'project-viewer' => 'viewer'];
    private const TZ = 'Europe/Istanbul';

    public function __construct(private ProjectsAccess $access) {}

    /** JSON metnini doğrular; hata varsa null ve neden döner. */
    public function parse(string $json): array
    {
        $data = json_decode($json, true);
        if (! is_array($data) || ($data['format'] ?? null) !== 'kanboard-aktarim') {
            throw new \InvalidArgumentException('Bu dosya bir Kanboard aktarım dosyası değil.');
        }
        foreach (['projects', 'columns', 'tasks', 'users'] as $key) {
            if (! isset($data[$key]) || ! is_array($data[$key])) {
                throw new \InvalidArgumentException("Aktarım dosyasında “{$key}” bölümü eksik.");
            }
        }

        return $data;
    }

    /** Kanboard kullanıcısı → bu firmadaki Projects erişimi olan üyelik (e-postaya göre). */
    public function matchUsers(array $data): array
    {
        $assignable = $this->access->assignableMemberships()->keyBy('user_id');
        $out = [];
        foreach ($data['users'] as $u) {
            $email = mb_strtolower(trim((string) ($u['email'] ?? '')));
            $label = trim((string) ($u['name'] ?? '')) ?: (string) ($u['username'] ?? '');
            $row = ['id' => (int) $u['id'], 'name' => $label, 'email' => $email, 'membership_id' => null, 'status' => 'Eşleşti'];
            if ($email === '') {
                $row['status'] = 'E-postası yok';
            } else {
                $user = User::whereRaw('lower(email) = ?', [$email])->first();
                if (! $user) {
                    $row['status'] = 'Bu e-postayla hesap yok';
                } elseif ($assignable->has($user->id)) {
                    $row['membership_id'] = $assignable[$user->id]->id;
                } else {
                    $row['status'] = 'Hesap var, Projects erişimi yok';
                }
            }
            $out[(int) $u['id']] = $row;
        }

        return $out;
    }

    public function preview(array $data): array
    {
        $existing = fn (string $class, array $ids) => $class::whereIn('kanboard_id', $ids)->count();
        $ids = fn (string $key) => array_map(fn ($r) => (int) $r['id'], $data[$key] ?? []);

        $users = $this->matchUsers($data);
        $noAuthor = count(array_filter($data['comments'] ?? [], fn ($c) => empty($users[(int) $c['user_id']]['membership_id'])));

        return [
            'counts' => [
                'projects' => [count($data['projects']), $existing(Project::class, $ids('projects'))],
                'tasks' => [count($data['tasks']), $existing(ProjectTask::class, $ids('tasks'))],
                'comments' => [count($data['comments'] ?? []), $existing(ProjectComment::class, $ids('comments'))],
                'subtasks' => [count($data['subtasks'] ?? []), $existing(ProjectSubtask::class, $ids('subtasks'))],
            ],
            'projects' => collect($data['projects'])->map(fn ($p) => [
                'name' => $this->cleanName($p['name']),
                'tasks' => count(array_filter($data['tasks'], fn ($t) => (int) $t['project_id'] === (int) $p['id'])),
                'columns' => count(array_filter($data['columns'], fn ($c) => (int) $c['project_id'] === (int) $p['id'])),
            ])->all(),
            'users' => array_values($users),
            'files' => count($data['files'] ?? []),
            'tags' => count($data['tags'] ?? []),
            'excluded' => count($data['excluded'] ?? []),
            'commentsWithoutAuthor' => $noAuthor,
        ];
    }

    public function import(array $data, int $importerMembershipId): array
    {
        $users = $this->matchUsers($data);
        $mid = fn ($kbUserId) => $users[(int) $kbUserId]['membership_id'] ?? null;
        $uname = fn ($kbUserId) => ($users[(int) $kbUserId]['name'] ?? '') ?: null;
        $report = ['projects' => 0, 'tasks' => 0, 'comments' => 0, 'subtasks' => 0, 'skipped' => 0];

        $tags = collect($data['tags'] ?? [])->keyBy('id');
        $taskTags = collect($data['task_tags'] ?? [])->groupBy('task_id');
        $files = collect($data['files'] ?? [])->groupBy('task_id');
        $subtasks = collect($data['subtasks'] ?? [])->groupBy('task_id');
        $comments = collect($data['comments'] ?? [])->groupBy('task_id');
        $columns = collect($data['columns'])->groupBy('project_id');
        $tasks = collect($data['tasks'])->groupBy('project_id');
        $members = collect($data['project_users'] ?? [])->groupBy('project_id');

        DB::transaction(function () use ($data, $importerMembershipId, $mid, $uname, &$report, $tags, $taskTags, $files, $subtasks, $comments, $columns, $tasks, $members) {
            foreach ($data['projects'] as $kp) {
                $project = Project::where('kanboard_id', $kp['id'])->first();
                if ($project === null) {
                    $managerKb = collect($members[$kp['id']] ?? [])->first(fn ($m) => ($m['role'] ?? '') === 'project-manager' && $mid($m['user_id']));
                    $project = Project::create([
                        'kanboard_id' => $kp['id'], 'name' => $this->cleanName($kp['name']), 'description' => $kp['description'] ?: null,
                        'status' => $kp['is_active'] ? 'active' : 'done', 'priority' => 'normal', 'color' => Project::COLORS[$report['projects'] % count(Project::COLORS)],
                        'manager_membership_id' => $managerKb ? $mid($managerKb['user_id']) : $importerMembershipId,
                        'created_by_membership_id' => $importerMembershipId,
                    ]);
                    $report['projects']++;
                    ProjectActivity::log($project, null, 'project.imported', "Kanboard'dan aktarıldı");
                }

                // Üyeler: yalnızca bu firmada eşleşen kullanıcılar; yönetici her zaman üyedir
                foreach ($members[$kp['id']] ?? [] as $m) {
                    if ($membership = $mid($m['user_id'])) {
                        ProjectMember::firstOrCreate(['project_id' => $project->id, 'membership_id' => $membership], ['role' => self::ROLE[$m['role']] ?? 'member']);
                    }
                }
                ProjectMember::firstOrCreate(['project_id' => $project->id, 'membership_id' => $project->manager_membership_id], ['role' => 'manager']);

                // Pano ve sütunlar (sütun adına göre eşleşir)
                $board = ProjectBoard::where('project_id', $project->id)->where('is_default', true)->first()
                    ?? ProjectBoard::create(['project_id' => $project->id, 'name' => 'Ana Pano', 'position' => 1, 'is_default' => true]);
                $colMap = [];
                foreach ($columns[$kp['id']] ?? collect() as $kc) {
                    $title = trim((string) $kc['title']);
                    $col = ProjectColumn::where('board_id', $board->id)->where('name', $title)->first()
                        ?? ProjectColumn::create([
                            'board_id' => $board->id, 'name' => $title, 'position' => (int) $kc['position'],
                            'wip_limit' => ((int) ($kc['task_limit'] ?? 0)) > 0 ? (int) $kc['task_limit'] : null,
                            'is_done' => mb_stripos($title, 'tamamland') !== false,
                        ]);
                    $colMap[(int) $kc['id']] = $col;
                }
                $fallback = reset($colMap) ?: null;

                foreach ($tasks[$kp['id']] ?? collect() as $kt) {
                    if (ProjectTask::where('kanboard_id', $kt['id'])->exists()) {
                        $report['skipped']++;
                        continue;
                    }
                    $col = $colMap[(int) $kt['column_id']] ?? $fallback;
                    if ($col === null) {
                        $report['skipped']++;
                        continue;
                    }
                    $closed = ! (int) $kt['is_active'];
                    $modified = $this->ts($kt['date_modification']);
                    $completed = ($closed || $col->is_done) ? ($this->ts($kt['date_completed']) ?? $modified ?? now()) : null;
                    $owner = (int) ($kt['owner_id'] ?? 0);
                    $assignee = $owner ? $mid($owner) : null;

                    $task = ProjectTask::create([
                        'kanboard_id' => $kt['id'], 'project_id' => $project->id, 'board_id' => $board->id, 'column_id' => $col->id,
                        'title' => mb_substr(trim((string) $kt['title']), 0, 200) ?: '(başlıksız)',
                        'description' => ($kt['description'] ?? '') !== '' ? $kt['description'] : null,
                        'priority' => self::PRIORITY[(int) $kt['priority']] ?? 'normal',
                        'assignee_membership_id' => $assignee, 'legacy_assignee' => $owner && ! $assignee ? $uname($owner) : null,
                        'start_date' => $this->day($kt['date_started']), 'due_date' => $this->day($kt['date_due']),
                        'estimate_minutes' => ((float) ($kt['time_estimated'] ?? 0)) > 0 ? (int) round($kt['time_estimated'] * 60) : null,
                        'position' => (int) $kt['position'], 'completed_at' => $completed,
                        'created_by_membership_id' => $mid($kt['creator_id'] ?? 0),
                        'labels' => ($names = collect($taskTags[$kt['id']] ?? [])->map(fn ($tt) => $tags[$tt['tag_id']]['name'] ?? null)->filter()->values()->all()) ? $names : null,
                        'legacy_files' => ($fn = collect($files[$kt['id']] ?? [])->pluck('name')->filter()->values()->all()) ? $fn : null,
                        'created_at' => $this->ts($kt['date_creation']) ?? now(), 'updated_at' => $modified ?? now(),
                    ]);
                    $report['tasks']++;

                    foreach ($subtasks[$kt['id']] ?? [] as $ks) {
                        ProjectSubtask::create([
                            'kanboard_id' => $ks['id'], 'task_id' => $task->id, 'title' => mb_substr((string) $ks['title'], 0, 200),
                            'assignee_membership_id' => $mid($ks['user_id'] ?? 0), 'position' => (int) $ks['position'],
                            'done_at' => (int) $ks['status'] === 2 ? ($completed ?? now()) : null,
                        ]);
                        $report['subtasks']++;
                    }
                    foreach ($comments[$kt['id']] ?? [] as $kc) {
                        if (trim((string) $kc['comment']) === '') {
                            continue;
                        }
                        $created = $this->ts($kc['date_creation']) ?? now();
                        ProjectComment::create([
                            'kanboard_id' => $kc['id'], 'task_id' => $task->id, 'body' => mb_substr((string) $kc['comment'], 0, 20000),
                            'membership_id' => $mid($kc['user_id'] ?? 0), 'legacy_author' => $mid($kc['user_id'] ?? 0) ? null : $uname($kc['user_id'] ?? 0),
                            'created_at' => $created, 'updated_at' => $created,
                        ]);
                        $report['comments']++;
                    }
                }
            }
        });

        return $report;
    }

    private function cleanName(string $name): string
    {
        return trim(preg_replace('/^[^\p{L}\p{N}]+/u', '', $name)) ?: trim($name);
    }

    private function ts(mixed $v): ?Carbon
    {
        return ((int) $v) > 0 ? Carbon::createFromTimestamp((int) $v, self::TZ) : null;
    }

    private function day(mixed $v): ?string
    {
        return $this->ts($v)?->toDateString();
    }
}
