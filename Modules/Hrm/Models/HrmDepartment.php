<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Departman; alt departmanlar parent_id ile ağaç oluşturur. */
class HrmDepartment extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_departments';

    protected $fillable = ['organization_id', 'parent_id', 'manager_id', 'name', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(HrmEmployee::class, 'manager_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * Tüm departmanları ağaç sırasıyla (üst, altları, sonraki üst…) ve derinlikle döndürür.
     *
     * @return \Illuminate\Support\Collection<int, self>  her öğede "depth" özelliği vardır
     */
    public static function tree(): \Illuminate\Support\Collection
    {
        $all = self::orderBy('name')->get();
        $byParent = $all->groupBy(fn (self $d) => $d->parent_id ?? 0);
        $out = new \Illuminate\Database\Eloquent\Collection;

        $walk = function (int $parent, int $depth) use (&$walk, $byParent, $out) {
            foreach ($byParent->get($parent, []) as $dept) {
                $dept->setAttribute('depth', $depth);
                $out->push($dept);
                $walk($dept->id, $depth + 1);
            }
        };
        $walk(0, 0);

        return $out;
    }

    /** Bu departmanın tüm alt (torun dahil) departman kimlikleri. */
    public function descendantIds(): array
    {
        $byParent = self::get(['id', 'parent_id'])->groupBy('parent_id');
        $ids = [];
        $stack = [$this->id];

        while ($stack) {
            $current = array_pop($stack);
            foreach ($byParent->get($current, []) as $child) {
                $ids[] = $child->id;
                $stack[] = $child->id;
            }
        }

        return $ids;
    }
}
