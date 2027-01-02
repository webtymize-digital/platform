<?php

namespace Modules\Crm\Http\Controllers;

use App\Core\Memberships\Models\Membership;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Crm\Models\CrmOption;
use Modules\Crm\Models\Lead;
use Modules\Crm\Models\Opportunity;
use Modules\Crm\Models\Stage;
use Modules\Crm\Models\Task;
use Modules\Crm\Support\CrmAccess;

/** Raporlar (yalnızca yönetici): fırsat sonuçları, potansiyel kaynakları, kullanıcı bazlı özet ve aylık kazanç. */
class ReportController
{
    public function __construct(private CrmAccess $access) {}

    public function index(Request $request): View
    {
        abort_unless($this->access->isAdmin(), 403);

        $tz = 'Europe/Istanbul';
        $to = $this->date($request->query('son'), $tz) ?? Carbon::now($tz);
        $from = $this->date($request->query('bas'), $tz) ?? (clone $to)->subDays(89);
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        $fromUtc = (clone $from)->startOfDay()->setTimezone(config('app.timezone'));
        $toUtc = (clone $to)->endOfDay()->setTimezone(config('app.timezone'));

        $wonIds = Stage::where('kind', 'won')->pluck('id');
        $lostIds = Stage::where('kind', 'lost')->pluck('id');

        $created = Opportunity::whereNull('archived_at')->whereBetween('created_at', [$fromUtc, $toUtc])->count();
        $won = Opportunity::whereIn('stage_id', $wonIds)->whereBetween('closed_at', [$fromUtc, $toUtc]);
        $lost = Opportunity::whereIn('stage_id', $lostIds)->whereBetween('closed_at', [$fromUtc, $toUtc]);
        $wonCount = (clone $won)->count();
        $lostCount = (clone $lost)->count();
        $wonSums = (clone $won)->selectRaw('currency, sum(amount) as s')->groupBy('currency')->pluck('s', 'currency')->all();

        // Kaynağa göre potansiyeller
        $sources = CrmOption::where('type', CrmOption::TYPE_LEAD_SOURCE)->pluck('name', 'id');
        $leadRows = Lead::whereBetween('created_at', [$fromUtc, $toUtc])->selectRaw('source_id, count(*) as n, sum(case when converted_at is null then 0 else 1 end) as c')->groupBy('source_id')->get()
            ->map(fn ($r) => ['name' => $r->source_id ? ($sources[$r->source_id] ?? 'Silinmiş kaynak') : 'Kaynak yok', 'n' => (int) $r->n, 'c' => (int) $r->c])->sortByDesc('n')->values();

        // Kullanıcı bazlı özet
        $openIds = Stage::where('kind', 'open')->pluck('id');
        $open = Opportunity::whereNull('archived_at')->whereIn('stage_id', $openIds)->selectRaw('owner_membership_id, count(*) as n')->groupBy('owner_membership_id')->pluck('n', 'owner_membership_id');
        $wonBy = Opportunity::whereIn('stage_id', $wonIds)->whereBetween('closed_at', [$fromUtc, $toUtc])->selectRaw('owner_membership_id, count(*) as n')->groupBy('owner_membership_id')->pluck('n', 'owner_membership_id');
        $tasksOpen = Task::where('status', '!=', 'done')->selectRaw('owner_membership_id, count(*) as n')->groupBy('owner_membership_id')->pluck('n', 'owner_membership_id');
        $tasksLate = Task::where('status', '!=', 'done')->whereNotNull('due_at')->where('due_at', '<', now())->selectRaw('owner_membership_id, count(*) as n')->groupBy('owner_membership_id')->pluck('n', 'owner_membership_id');
        $names = Membership::with('user:id,name')->whereIn('id', collect([$open, $wonBy, $tasksOpen, $tasksLate])->flatMap(fn ($c) => $c->keys())->filter()->unique())->get()->mapWithKeys(fn ($m) => [$m->id => $m->user?->name]);
        $users = $names->map(fn ($name, $id) => ['name' => $name ?: '—', 'open' => (int) ($open[$id] ?? 0), 'won' => (int) ($wonBy[$id] ?? 0), 'tasks' => (int) ($tasksOpen[$id] ?? 0), 'late' => (int) ($tasksLate[$id] ?? 0)])->sortBy('name')->values();

        // Son 6 ay kazanılan tutar (₺)
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $m = Carbon::now($tz)->startOfMonth()->subMonths($i);
            $sum = (float) Opportunity::whereIn('stage_id', $wonIds)->where('currency', 'TRY')
                ->whereBetween('closed_at', [(clone $m)->setTimezone(config('app.timezone')), (clone $m)->endOfMonth()->setTimezone(config('app.timezone'))])->sum('amount');
            $months[] = ['label' => $m->format('m.Y'), 'sum' => $sum];
        }

        return view('crm::reports.index', [
            'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'),
            'created' => $created, 'wonCount' => $wonCount, 'lostCount' => $lostCount, 'wonSums' => $wonSums,
            'rate' => ($wonCount + $lostCount) > 0 ? round($wonCount / ($wonCount + $lostCount) * 100) : null,
            'leadRows' => $leadRows, 'users' => $users, 'months' => $months, 'monthMax' => max(1, ...array_column($months, 'sum')),
        ]);
    }

    private function date(?string $v, string $tz): ?Carbon
    {
        if ($v === null || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || ! checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4))) {
            return null;
        }

        return Carbon::parse($v, $tz);
    }
}
