<?php

namespace Modules\Crm\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\Crm\Models\Activity;
use Modules\Crm\Models\EmailTemplate;
use Modules\Crm\Models\Opportunity;
use Modules\Crm\Models\Task;

/** Bir kaydın detay sayfasındaki görev, aktivite ve e-posta bölümünün verisi. */
class Timeline
{
    /** @return array{activities: Collection, tasks: Collection, templates: Collection, opportunities: Collection} */
    public static function for(string $type, Model $record): array
    {
        $access = app(CrmAccess::class);

        $opportunities = collect();
        if (in_array($type, ['company', 'contact'], true)) {
            $opportunities = $access->scope(Opportunity::query())->with('stage:id,name')
                ->where($type === 'company' ? 'company_id' : 'contact_id', $record->id)
                ->whereNull('archived_at')->orderByDesc('id')->limit(20)->get();
        }

        return [
            'activities' => Activity::with('author.user:id,name')->where('related_type', $type)->where('related_id', $record->id)
                ->orderByDesc('occurred_at')->orderByDesc('id')->limit(100)->get(),
            'tasks' => $access->scope(Task::query())->with('owner.user:id,name')->where('related_type', $type)->where('related_id', $record->id)
                ->orderByRaw('case when status = ? then 1 else 0 end', ['done'])->orderBy('due_at')->limit(50)->get(),
            'templates' => $access->canWrite() ? EmailTemplate::orderBy('name')->get() : collect(),
            'opportunities' => $opportunities,
        ];
    }
}
