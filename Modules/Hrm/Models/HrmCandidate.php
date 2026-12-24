<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Aday. Kişisel veridir: saklama süresi sonunda anonimleştirilir ya da silinir. */
class HrmCandidate extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_candidates';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['retention_until' => 'date', 'anonymized_at' => 'datetime'];
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function isAnonymized(): bool
    {
        return $this->anonymized_at !== null;
    }

    /** @return array<int,string> */
    public function tagList(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->tags))));
    }

    public function applications(): HasMany
    {
        return $this->hasMany(HrmApplication::class, 'candidate_id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(HrmCandidateFile::class, 'candidate_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrmEmployee::class, 'employee_id');
    }
}
