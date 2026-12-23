<?php

namespace Modules\Hrm\Models;

use App\Core\Files\Models\StoredFile;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrmDocument extends Model
{
    use BelongsToOrganization;

    protected $table = 'hrm_documents';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['issued_at' => 'date', 'expires_at' => 'date', 'renew_at' => 'date', 'is_current' => 'boolean'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrmEmployee::class, 'employee_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(HrmDocumentCategory::class, 'category_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    /** valid | expiring (30 gün içinde) | expired | none (geçerlilik tarihi yok) */
    public function validity(): string
    {
        if (! $this->expires_at) {
            return 'none';
        }

        if ($this->expires_at->lt(today())) {
            return 'expired';
        }

        return $this->expires_at->lte(today()->addDays(30)) ? 'expiring' : 'valid';
    }
}
