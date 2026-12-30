<?php

namespace Modules\Hrm\Support;

use Illuminate\Support\Collection;
use Modules\Hrm\Models\HrmReview;

/**
 * Değerlendirme sonuçları: dönemde gönderilmiş değerlendirmelerden tür bazında ortalama ve genel puan (0-100).
 * Genel puan = yönetici değerlendirmesi ortalaması; öz değerlendirme ayrı gösterilir.
 */
final class ReviewResults
{
    /**
     * @param  Collection<int,int>|array<int,int>  $employeeIds
     * @return array<int,array{types: array<string,array{count:int,mean:?float}>, overall: ?float}>  [personel id]
     */
    public static function build(int $cycleId, $employeeIds): array
    {
        $rows = HrmReview::where('cycle_id', $cycleId)->whereIn('employee_id', collect($employeeIds)->all())->where('status', 'submitted')->whereIn('type', array_keys(HrmReview::TYPES))
            ->get(['employee_id', 'type', 'score'])->groupBy('employee_id');

        $out = [];
        foreach (collect($employeeIds) as $id) {
            $byType = ($rows->get($id) ?? collect())->groupBy('type');
            $types = [];
            foreach (array_keys(HrmReview::TYPES) as $type) {
                $g = $byType->get($type) ?? collect();
                $types[$type] = ['count' => $g->count(), 'mean' => $g->isEmpty() ? null : round((float) $g->avg('score'), 2)];
            }
            $out[$id] = ['types' => $types, 'overall' => $types['manager']['mean']];
        }

        return $out;
    }
}
