<?php

namespace Modules\Crm\Http\Controllers;

use Illuminate\View\View;
use Modules\Crm\Models\Company;
use Modules\Crm\Models\Contact;
use Modules\Crm\Models\Lead;
use Modules\Crm\Models\Opportunity;
use Modules\Crm\Models\Task;
use Modules\Crm\Models\Activity;
use Modules\Crm\Models\Stage;
use Modules\Crm\Support\Related;
use Modules\Crm\Support\CrmDefaults;
use Modules\Crm\Support\CrmAccess;
use Modules\Crm\Support\Info;

class HomeController
{
    public function __construct(private CrmAccess $access) {}

    public function home(): View
    {
        CrmDefaults::ensure();
        $openOpps = fn () => $this->access->scope(Opportunity::query())->whereNull('archived_at')->whereHas('stage', fn ($q) => $q->where('kind', 'open'));
        $closedOpps = fn (string $kind) => $this->access->scope(Opportunity::query())->whereNull('archived_at')->whereHas('stage', fn ($q) => $q->where('kind', $kind));
        $companies = $this->access->scope(Company::query())->whereNull('archived_at');
        $contacts = $this->access->scope(Contact::query())->whereNull('archived_at');

        $myTasks = fn () => $this->access->scope(Task::query())->where('owner_membership_id', $this->access->membershipId())->where('status', '!=', 'done');

        return view('crm::home', [
            'announcements' => \Modules\Crm\Models\Announcement::live()->orderByDesc('publish_at')->limit(3)->get(['id', 'title', 'publish_at']),
            'upcomingTasks' => $myTasks()->whereNotNull('due_at')->where('due_at', '>=', now())->where('due_at', '<=', now()->addDays(7))->orderBy('due_at')->limit(6)->get(),
            'overdueTasks' => $myTasks()->whereNotNull('due_at')->where('due_at', '<', now())->orderBy('due_at')->limit(6)->get(),
            'recentActivities' => Related::visibleActivities(Activity::query(), $this->access)->with('author.user:id,name')->orderByDesc('occurred_at')->orderByDesc('id')->limit(8)->get(),
            'stageChart' => $this->stageChart(),
            'myTaskCount' => $myTasks()->count(),
            'myOverdue' => $myTasks()->whereNotNull('due_at')->where('due_at', '<', now())->count(),
            'stats' => ['companies' => (clone $companies)->count(), 'contacts' => (clone $contacts)->count(),
                'leads' => $this->access->scope(Lead::query())->whereNull('archived_at')->whereNull('converted_at')->count(),
                'open' => $openOpps()->count(), 'won' => $closedOpps('won')->count(), 'lost' => $closedOpps('lost')->count(),
            ],
            'openAmount' => (float) $openOpps()->where('currency', 'TRY')->sum('amount'),
            'recentCompanies' => (clone $companies)->latest('id')->limit(6)->get(['id', 'name', 'city', 'created_at']),
            'recentContacts' => (clone $contacts)->with('company:id,name')->latest('id')->limit(6)->get(),
            'isAdmin' => $this->access->isAdmin(),
        ]);
    }

    public function about(): View
    {
        return view('crm::about', ['version' => Info::VERSION]);
    }

    /** Varsayılan satış hattındaki açık (arşivlenmemiş) fırsatların aşamalara göre dağılımı. */
    private function stageChart(): array
    {
        $pipeline = \Modules\Crm\Models\Pipeline::where('is_default', true)->first() ?? \Modules\Crm\Models\Pipeline::orderBy('position')->first();
        if ($pipeline === null) {
            return ['pipeline' => null, 'rows' => [], 'max' => 0];
        }
        $counts = $this->access->scope(Opportunity::query())->whereNull('archived_at')->where('pipeline_id', $pipeline->id)
            ->selectRaw('stage_id, count(*) as n')->groupBy('stage_id')->pluck('n', 'stage_id');
        $rows = Stage::where('pipeline_id', $pipeline->id)->orderBy('position')->get()
            ->map(fn (Stage $s) => ['name' => $s->name, 'kind' => $s->kind, 'n' => (int) ($counts[$s->id] ?? 0)])->all();

        return ['pipeline' => $pipeline->name, 'rows' => $rows, 'max' => max(1, ...($rows ? array_column($rows, 'n') : [1]))];
    }
}
