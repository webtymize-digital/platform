<?php

namespace Modules\Crm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Crm\Models\EmailTemplate;
use Modules\Crm\Support\CrmAccess;

/** Ayarlar > E-posta şablonları (yalnızca yönetici). */
class EmailTemplateController
{
    public function __construct(private CrmAccess $access, private AuditLogger $audit) {}

    public function index(): View
    {
        abort_unless($this->access->isAdmin(), 403);

        return view('crm::settings.templates', ['templates' => EmailTemplate::orderBy('name')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->access->isAdmin(), 403);
        $template = EmailTemplate::create($this->validated($request));
        $this->audit->tenant('crm.template.created', "E-posta şablonu eklendi: {$template->name}", $template);

        return back()->with('status', 'Şablon eklendi.');
    }

    public function update(Request $request, int $template): RedirectResponse
    {
        abort_unless($this->access->isAdmin(), 403);
        $template = EmailTemplate::findOrFail($template);
        $template->update($this->validated($request));
        $this->audit->tenant('crm.template.updated', "E-posta şablonu güncellendi: {$template->name}", $template);

        return back()->with('status', 'Şablon güncellendi.');
    }

    public function destroy(int $template): RedirectResponse
    {
        abort_unless($this->access->isAdmin(), 403);
        $template = EmailTemplate::findOrFail($template);
        $this->audit->tenant('crm.template.deleted', "E-posta şablonu silindi: {$template->name}", $template);
        $template->delete();

        return back()->with('status', 'Şablon silindi.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:10000'],
        ]);
    }
}
