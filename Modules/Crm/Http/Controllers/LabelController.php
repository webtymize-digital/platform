<?php

namespace Modules\Crm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Crm\Models\Company;
use Modules\Crm\Models\Contact;
use Modules\Crm\Models\Lead;
use Modules\Crm\Support\CrmAccess;

/** Ayarlar > Etiketler: kayıtlarda kullanılan etiketleri listeler, yeniden adlandırır ya da kaldırır (yalnızca yönetici). */
class LabelController
{
    private const MODELS = ['Şirket' => Company::class, 'Kişi' => Contact::class, 'Potansiyel' => Lead::class];

    public function __construct(private CrmAccess $access, private AuditLogger $audit) {}

    public function index(): View
    {
        abort_unless($this->access->isAdmin(), 403);
        $counts = [];
        foreach (self::MODELS as $label => $model) {
            $model::whereNotNull('labels')->select('id', 'labels')->chunkById(500, function ($rows) use (&$counts) {
                foreach ($rows as $r) {
                    foreach ((array) $r->labels as $l) {
                        $counts[$l] = ($counts[$l] ?? 0) + 1;
                    }
                }
            });
        }
        ksort($counts, SORT_NATURAL | SORT_FLAG_CASE);

        return view('crm::settings.labels', ['counts' => $counts]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($this->access->isAdmin(), 403);
        $old = trim((string) $request->input('old'));
        $new = mb_substr(trim((string) $request->input('name')), 0, 40);
        abort_if($old === '' || $new === '', 422, 'Etiket adı boş olamaz.');
        $n = $this->rewrite($old, $new);
        $this->audit->tenant('crm.label.renamed', "Etiket yeniden adlandırıldı: {$old} → {$new} ({$n} kayıt)");

        return back()->with('status', "Etiket güncellendi ({$n} kayıt).");
    }

    public function destroy(Request $request): RedirectResponse
    {
        abort_unless($this->access->isAdmin(), 403);
        $old = trim((string) $request->input('old'));
        abort_if($old === '', 422);
        $n = $this->rewrite($old, null);
        $this->audit->tenant('crm.label.deleted', "Etiket kaldırıldı: {$old} ({$n} kayıt)");

        return back()->with('status', "Etiket kaldırıldı ({$n} kayıt).");
    }

    /** Etiketi tüm kayıtlarda değiştirir (null ise kaldırır). @return int etkilenen kayıt sayısı */
    private function rewrite(string $old, ?string $new): int
    {
        $touched = 0;
        foreach (self::MODELS as $model) {
            $model::whereNotNull('labels')->chunkById(300, function ($rows) use ($old, $new, &$touched) {
                foreach ($rows as $r) {
                    $list = (array) $r->labels;
                    if (! in_array($old, $list, true)) {
                        continue;
                    }
                    $list = collect($list)->map(fn ($l) => $l === $old ? $new : $l)->filter()->unique()->values()->all();
                    DB::table($r->getTable())->where('id', $r->id)->update(['labels' => $list ? json_encode($list) : null]);
                    $touched++;
                }
            });
        }

        return $touched;
    }
}
