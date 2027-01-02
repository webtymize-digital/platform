<?php

namespace Modules\Crm\Http\Controllers;

use Illuminate\View\View;
use Modules\Crm\Models\Company;
use Modules\Crm\Models\Contact;
use Modules\Crm\Support\CrmAccess;
use Modules\Crm\Support\Info;

class HomeController
{
    public function __construct(private CrmAccess $access) {}

    public function home(): View
    {
        $companies = $this->access->scope(Company::query())->whereNull('archived_at');
        $contacts = $this->access->scope(Contact::query())->whereNull('archived_at');

        return view('crm::home', [
            'stats' => ['companies' => (clone $companies)->count(), 'contacts' => (clone $contacts)->count()],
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
