<?php

namespace App\Core\Files\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Firmaya ait yüklenmiş dosya kaydı. Dosya diskte rastgele adla, firmanın klasöründe durur. */
class StoredFile extends Model
{
    use BelongsToOrganization;

    protected $table = 'files';

    protected $fillable = ['organization_id', 'owner_type', 'owner_id', 'disk', 'path', 'original_name', 'size', 'mime', 'uploaded_by_user_id'];

    protected $hidden = ['disk', 'path'];

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    public function humanSize(): string
    {
        return $this->size >= 1048576 ? round($this->size / 1048576, 1).' MB' : max(1, (int) round($this->size / 1024)).' KB';
    }
}
