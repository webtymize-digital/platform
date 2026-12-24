<?php

namespace Modules\Hrm\Models;

use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Toplu içe aktarma oturumu. Satırlar kişisel veri içerdiği için şifreli saklanır ve uygulanınca silinir. */
class HrmImport extends Model
{
    use BelongsToOrganization;

    public const STATUS_LABELS = ['uploaded' => 'Önizleme bekliyor', 'done' => 'Uygulandı', 'discarded' => 'Vazgeçildi'];

    public const MATCH_LABELS = ['employee_number' => 'Personel numarası', 'email' => 'E-posta', 'none' => 'Eşleştirme yapma (hepsi yeni)'];

    public const MODE_LABELS = ['create_only' => 'Yalnızca yeni kayıt ekle (var olanları atla)', 'upsert' => 'Yeni ekle, var olanları güncelle'];

    protected $table = 'hrm_imports';

    protected $guarded = ['id', 'organization_id'];

    protected $hidden = ['rows'];

    protected function casts(): array
    {
        return ['headers' => 'array', 'rows' => 'encrypted:array', 'mapping' => 'array', 'summary' => 'array'];
    }
}
