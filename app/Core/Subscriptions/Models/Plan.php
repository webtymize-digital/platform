<?php

namespace App\Core\Subscriptions\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Kapasite paketi (Başlangıç, Business, Pro): işletme genelinde ortak kullanıcı ve depolama limiti. */
class Plan extends Model
{
    protected $fillable = ['key', 'name', 'max_users', 'storage_mb', 'sort', 'is_active'];

    protected function casts(): array
    {
        return ['max_users' => 'integer', 'storage_mb' => 'integer', 'sort' => 'integer', 'is_active' => 'boolean'];
    }

    public function prices(): HasMany
    {
        return $this->hasMany(ProductPrice::class);
    }

    public function bundles(): HasMany
    {
        return $this->hasMany(BundlePrice::class);
    }

    public function summary(): string
    {
        return $this->name.' · '.$this->max_users.' kullanıcı · '.self::formatStorage($this->storage_mb);
    }

    public static function formatStorage(int $mb): string
    {
        return $mb >= 1024 ? rtrim(rtrim(number_format($mb / 1024, 1, ',', '.'), '0'), ',').' GB' : $mb.' MB';
    }
}
