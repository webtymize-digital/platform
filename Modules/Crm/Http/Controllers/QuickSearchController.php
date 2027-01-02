<?php

namespace Modules\Crm\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Crm\Http\Controllers\Concerns\PreparesRecords;
use Modules\Crm\Models\Company;
use Modules\Crm\Models\Contact;
use Modules\Crm\Models\Lead;
use Modules\Crm\Models\Opportunity;
use Modules\Crm\Models\Task;
use Modules\Crm\Support\CrmAccess;

/** Üstteki genel arama: yalnızca kullanıcının görebildiği şirket ve kişiler döner. */
class QuickSearchController
{
    use PreparesRecords;

    public function __construct(private CrmAccess $access) {}

    public function __invoke(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2 || mb_strlen($q) > 80) {
            return response()->json(['results' => []]);
        }
        $op = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $like = $this->like($q);
        $out = [];

        foreach ($this->access->scope(Company::query())->whereNull('archived_at')->where('name', $op, $like)->orderBy('name')->limit(6)->get(['id', 'name', 'city']) as $c) {
            $out[] = ['group' => 'Şirket', 'label' => $c->name, 'sub' => (string) $c->city, 'url' => route('crm.companies.show', $c->id)];
        }
        $contacts = $this->access->scope(Contact::query())->whereNull('archived_at')->with('company:id,name')
            ->where(fn ($w) => $w->where('first_name', $op, $like)->orWhere('last_name', $op, $like)->orWhere('email', $op, $like))
            ->orderBy('first_name')->limit(6)->get();
        foreach ($contacts as $c) {
            $out[] = ['group' => 'Kişi', 'label' => $c->fullName(), 'sub' => (string) ($c->company?->name ?? $c->email), 'url' => route('crm.contacts.show', $c->id)];
        }

        $leads = $this->access->scope(Lead::query())->whereNull('archived_at')
            ->where(fn ($w) => $w->where('first_name', $op, $like)->orWhere('last_name', $op, $like)->orWhere('company_name', $op, $like)->orWhere('email', $op, $like))
            ->orderByDesc('id')->limit(5)->get();
        foreach ($leads as $l) {
            $out[] = ['group' => 'Potansiyel', 'label' => $l->fullName(), 'sub' => (string) ($l->company_name ?: $l->email), 'url' => route('crm.leads.show', $l->id)];
        }
        foreach ($this->access->scope(Opportunity::query())->whereNull('archived_at')->where('name', $op, $like)->orderByDesc('id')->limit(5)->get(['id', 'name']) as $o) {
            $out[] = ['group' => 'Fırsat', 'label' => $o->name, 'sub' => '', 'url' => route('crm.opportunities.show', $o->id)];
        }
        foreach ($this->access->scope(Task::query())->where('status', '!=', 'done')->where('title', $op, $like)->orderByDesc('id')->limit(5)->get(['id', 'title']) as $t) {
            $out[] = ['group' => 'Görev', 'label' => $t->title, 'sub' => '', 'url' => route('crm.tasks.show', $t->id)];
        }

        return response()->json(['results' => $out]);
    }
}
