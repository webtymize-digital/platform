<?php

namespace App\Core\Subscriptions\Models;

use Illuminate\Database\Eloquent\Model;

/** Birden fazla ürün birlikte alındığında uygulanan indirimli toplam fiyat (paket ve dönem bazında, KDV dahil). */
class BundlePrice extends Model
{
    protected $fillable = ['plan_id', 'product_keys', 'monthly_price', 'yearly_price'];

    protected function casts(): array
    {
        return ['monthly_price' => 'decimal:2', 'yearly_price' => 'decimal:2'];
    }

    /** Ürün anahtarlarını tek biçime getirir: sıralı, tekrarsız, virgülle → "crm,hrm" */
    public static function normalizeKeys(array $keys): string
    {
        $keys = array_values(array_unique(array_filter(array_map('strval', $keys))));
        sort($keys);

        return implode(',', $keys);
    }

    public function keys(): array
    {
        return explode(',', $this->product_keys);
    }
}
