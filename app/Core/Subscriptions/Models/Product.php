<?php

namespace App\Core\Subscriptions\Models;

use Illuminate\Database\Eloquent\Model;

/** Ürün kataloğu (firmaya bağlı değildir). */
class Product extends Model
{
    public const PROJECTS = 'projects';
    public const CRM = 'crm';
    public const HRM = 'hrm';

    /** Ürünün müşteri alanındaki adres öneki */
    public const PATHS = [
        self::PROJECTS => '/projeler',
        self::CRM => '/crm',
        self::HRM => '/ik',
    ];

    protected $fillable = ['key', 'name', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
