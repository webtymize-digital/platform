<?php

namespace Modules\Projects\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Projects\Models\ProjectTask;
use Modules\Projects\Support\ProjectsAccess;

/** Takvim: görevlerin teslim tarihlerini ay, hafta ve gün görünümünde gösterir (yalnızca kullanıcının görebildiği projeler). */
class CalendarController
{
    public const MONTHS = ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
    public const DAYS = ['Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi', 'Pazar'];

    public function __construct(private ProjectsAccess $access) {}

    public function index(Request $request): View
    {
        $mode = in_array($request->query('gorunum'), ['ay', 'hafta', 'gun'], true) ? $request->query('gorunum') : 'ay';
        try {
            $date = Carbon::parse((string) $request->query('tarih', today()->toDateString()))->startOfDay();
        } catch (\Throwable) {
            $date = today();
        }

        [$from, $to, $prev, $next, $title] = match ($mode) {
            'gun' => [$date->copy(), $date->copy(), $date->copy()->subDay(), $date->copy()->addDay(), $date->day.' '.self::MONTHS[$date->month - 1].' '.$date->year.', '.self::DAYS[$date->dayOfWeekIso - 1]],
            'hafta' => [$date->copy()->startOfWeek(), $date->copy()->endOfWeek()->startOfDay(), $date->copy()->subWeek(), $date->copy()->addWeek(),
                $date->copy()->startOfWeek()->format('d.m.Y').' – '.$date->copy()->endOfWeek()->format('d.m.Y')],
            default => [$date->copy()->startOfMonth()->startOfWeek(), $date->copy()->endOfMonth()->endOfWeek()->startOfDay(), $date->copy()->subMonthNoOverflow(), $date->copy()->addMonthNoOverflow(),
                self::MONTHS[$date->month - 1].' '.$date->year],
        };

        $projects = $this->access->visibleProjects()->orderBy('name')->get(['id', 'name', 'color']);
        $projectId = (int) $request->query('proje', 0);
        if ($projectId && ! $projects->contains('id', $projectId)) {
            $projectId = 0;
        }
        $mine = (bool) $request->query('benim');

        $tasks = ProjectTask::with(['project:id,name,color', 'assignee.user:id,name'])
            ->whereIn('project_id', $projectId ? [$projectId] : $projects->pluck('id'))
            ->whereNull('archived_at')
            ->whereBetween('due_date', [$from->toDateString(), $to->toDateString()])
            ->when($mine, fn ($q) => $q->where('assignee_membership_id', $this->access->membershipId()))
            ->orderByRaw('completed_at is not null')->orderBy('title')->limit(1500)->get()
            ->groupBy(fn ($t) => $t->due_date->toDateString());

        return view('projects::calendar', [
            'mode' => $mode, 'date' => $date, 'from' => $from, 'to' => $to, 'title' => $title,
            'prev' => $prev->toDateString(), 'next' => $next->toDateString(),
            'tasksByDay' => $tasks, 'projects' => $projects, 'projectId' => $projectId, 'mine' => $mine,
            'months' => self::MONTHS, 'days' => self::DAYS,
        ]);
    }
}
