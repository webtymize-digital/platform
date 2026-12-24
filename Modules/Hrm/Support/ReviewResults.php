<?php

namespace Modules\Hrm\Support;

use Illuminate\Support\Collection;
use Modules\Hrm\Models\HrmReview;

/**
 * Değerlendirme sonuçları: dönemde gönderilmiş değerlendirmelerden tür bazında ortalama ve genel puan.
 * Genel puan = yönetici, ekip arkadaşı ve ast ortalamalarının ortalaması (öz değerlendirme hariç; ayrı gösterilir).
 */
final class ReviewResults
{
    /** Ekip arkadaşı / ast sonucunda gizlilik için gereken en az yanıt sayısı (yönetim hariç). */
    public const MIN_ANONYMOUS = 2;

    /**
     * @param  Collection<int,int>|array<int,int>  $employeeIds
     * @return array<int,array{types: array<string,array{count:int,mean:?float}>, overall: ?float}>  [personel id]
     */
    public static function build(int $cycleId, $employeeIds): array
    {
        $rows = HrmReview::where('cycle_id', $cycleId)->whereIn('employee_id', collect($employeeIds)->all())->where('status', 'submitted')->get(['employee_id', 'type', 'score'])
            ->groupBy('employee_id');

        $out = [];
        foreach (collect($employeeIds) as $id) {
            $byType = ($rows->get($id) ?? collect())->groupBy('type');
            $types = [];
            foreach (array_keys(HrmReview::TYPES) as $type) {
                $g = $byType->get($type) ?? collect();
                $types[$type] = ['count' => $g->count(), 'mean' => $g->isEmpty() ? null : round((float) $g->avg('score'), 2)];
            }
            $means = collect(['manager', 'peer', 'subordinate'])->map(fn ($t) => $types[$t]['mean'])->filter(fn ($m) => $m !== null);
            $out[$id] = ['types' => $types, 'overall' => $means->isEmpty() ? null : round((float) $means->avg(), 2)];
        }

        return $out;
    }
}
