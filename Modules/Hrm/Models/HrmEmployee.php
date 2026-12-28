<?php

namespace Modules\Hrm\Models;

use App\Core\Memberships\Models\Membership;
use App\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Personel kaydı: işletmede çalışan kişiyi temsil eder. Kullanıcı hesabından (Membership) bağımsızdır;
 * hesabı olmayan personel de olur, hesap sonradan bağlanır ya da kaldırılır.
 */
class HrmEmployee extends Model
{
    use BelongsToOrganization;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_LEFT = 'left';

    public const GENDERS = ['kadin' => 'Kadın', 'erkak' => 'Erkek', 'diger' => 'Belirtmek istemiyorum / Diğer'];

    public const MARITAL = ['bekar' => 'Bekâr', 'evli' => 'Evli', 'dul' => 'Dul', 'bosanmis' => 'Boşanmış'];

    public const EMPLOYMENT_TYPES = [
        'tam_zamanli' => 'Tam zamanlı',
        'yari_zamanli' => 'Yarı zamanlı',
        'sozlesmeli' => 'Sözleşmeli',
        'stajyer' => 'Stajyer',
        'gecici' => 'Geçici / dönemlik',
    ];

    protected $table = 'hrm_employees';

    protected $guarded = ['id', 'organization_id'];

    protected $hidden = ['national_id'];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'hire_date' => 'date',
            'probation_end_date' => 'date',
            'contract_end_date' => 'date',
            'left_at' => 'date',
            'archived_at' => 'datetime',
            'national_id' => 'encrypted',
        ];
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(HrmDepartment::class, 'department_id');
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(HrmPosition::class, 'position_id');
    }

    public function jobTitle(): BelongsTo
    {
        return $this->belongsTo(HrmJobTitle::class, 'job_title_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(HrmBranch::class, 'branch_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'manager_id');
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(HrmEmployeeHistory::class, 'employee_id');
    }

    /** Kimlik numarasını gizler: 12345678901 → •••••••8901 (yıldız yerine nokta: yazı tipinde yamuk görünmesin) */
    public function maskedNationalId(): ?string
    {
        $id = $this->national_id;

        return $id === null || $id === '' ? null : str_repeat('•', max(0, mb_strlen($id) - 4)).mb_substr($id, -4);
    }
}
