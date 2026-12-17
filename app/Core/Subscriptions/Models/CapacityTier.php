<?php

namespace App\Core\Subscriptions\Models;

use Illuminate\Database\Eloquent\Model;

/** Kapasite paketi: kullanıcı aralığı ve ürün başına aylık/yıllık fiyat. Firmaya bağlı değildir. */
class CapacityTier extends Model
{
    protected $fillable = ['min_users', 'max_users', 'monthly_price', 'yearly_price', 'is_active'];

    protected function casts(): array
    {
        return [
            'min_users' => 'integer',
            'max_users' => 'integer',
            'monthly_price' => 'decimal:2',
            'yearly_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function label(): string
    {
        return $this->min_users.'–'.$this->max_users.' kullanıcı';
    }

    public function priceFor(string $period): float
    {
        return (float) ($period === Subscription::PERIOD_YEARLY ? $this->yearly_price : $this->monthly_price);
    }

    public static function formatPrice(float $amount): string
    {
        return number_format($amount, 2, ',', '.').' ₺';
    }
}
