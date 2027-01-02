<?php

namespace Modules\Crm\Http\Controllers;

use Illuminate\View\View;
use Modules\Crm\Models\Company;
use Modules\Crm\Models\Contact;
use Modules\Crm\Models\Lead;
use Modules\Crm\Models\Opportunity;
use Modules\Crm\Models\Task;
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
            'myTasks' => $myTasks()->orderByRaw('case when due_at is null then 1 else 0 end')->orderBy('due_at')->limit(6)->get(),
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
}
