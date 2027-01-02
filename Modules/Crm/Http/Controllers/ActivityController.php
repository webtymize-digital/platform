<?php

namespace Modules\Crm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Crm\Http\Controllers\Concerns\PreparesRecords;
use Modules\Crm\Models\Activity;
use Modules\Crm\Support\CrmAccess;
use Modules\Crm\Support\Related;

class ActivityController
{
    use PreparesRecords;

    public function __construct(private CrmAccess $access, private AuditLogger $audit) {}

    /** Tüm aktiviteler: kullanıcı yalnızca görebildiği kayıtların aktivitelerini görür. */
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $tur = (string) $request->query('tur', '');
        $op = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $query = Activity::query()->with('author.user:id,name')
            ->when(! $this->access->isAdmin(), fn (Builder $x) => $x->where(function (Builder $w) {
                foreach (Related::TYPES as $type => $def) {
                    $w->orWhere(fn (Builder $y) => $y->where('related_type', $type)
                        ->whereIn('related_id', $this->access->scope($def['model']::query())->select('id')));
                }
            }))
            ->when(isset(Activity::TYPES[$tur]), fn ($x) => $x->where('type', $tur))
            ->when($q !== '', fn ($x) => $x->where('subject', $op, $this->like($q)))
            ->when($request->filled('yazan') && $this->access->isAdmin(), fn ($x) => $x->where('created_by_membership_id', (int) $request->query('yazan')))
            ->orderByDesc('occurred_at')->orderByDesc('id');

        $activities = $query->paginate(30)->withQueryString();

        return view('crm::activities.index', [
            'activities' => $activities, 'q' => $q, 'tur' => $tur, 'related' => Related::labelsFor($activities->items(), $this->access),
            'authors' => $this->access->isAdmin() ? $this->access->assignableMemberships() : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->access->canWrite(), 403);
        $v = $request->validate([
            'related_type' => ['required', 'string', 'max:20'],
            'related_id' => ['required', 'integer'],
            'type' => ['required', 'in:'.implode(',', array_keys(Activity::TYPES))],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:5000'],
            'occurred_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ]);
        $rel = Related::find($v['related_type'], $v['related_id'], $this->access);
        abort_if($rel === null, 404);

        $when = ($v['occurred_at'] ?? null)
            ? Carbon::createFromFormat('Y-m-d\TH:i', $v['occurred_at'], 'Europe/Istanbul')->setTimezone(config('app.timezone'))
            : now();
        $activity = Activity::create([
            'type' => $v['type'], 'subject' => $v['subject'], 'body' => $v['body'] ?? null, 'occurred_at' => $when,
            'related_type' => $v['related_type'], 'related_id' => (int) $v['related_id'],
            'created_by_membership_id' => $this->access->membershipId(),
        ]);
        $this->audit->tenant('crm.activity.created', 'Aktivite eklendi: '.$activity->subject, $activity);

        return redirect(Related::url($v['related_type'], $rel->id))->with('status', 'Aktivite eklendi.');
    }

    public function destroy(int $activity): RedirectResponse
    {
        $activity = Activity::find($activity);
        abort_if($activity === null, 404);
        $rel = Related::find($activity->related_type, $activity->related_id, $this->access);
        abort_if($rel === null && ! $this->access->isAdmin(), 404);
        abort_unless($this->access->isAdmin() || ((int) $activity->created_by_membership_id === (int) $this->access->membershipId() && $this->access->canWrite()), 403);

        $this->audit->tenant('crm.activity.deleted', 'Aktivite silindi: '.$activity->subject, $activity);
        $activity->delete();

        return back()->with('status', 'Aktivite silindi.');
    }
}
