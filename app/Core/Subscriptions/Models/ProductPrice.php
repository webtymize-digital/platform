<?php

namespace App\Core\Subscriptions\Models;

use Illuminate\Database\Eloquent\Model;

/** Bir ürünün bir paketteki aylık ve yıllık fiyatı (KDV dahil). */
class ProductPrice extends Model
{
    protected $fillable = ['plan_id', 'product_key', 'monthly_price', 'yearly_price'];

    protected function casts(): array
    {
        return ['monthly_price' => 'decimal:2', 'yearly_price' => 'decimal:2'];
    }
}
