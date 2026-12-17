<?php

namespace App\Admin\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/** Webtymize yönetim paneli kullanıcısı. Müşteri hesaplarıyla (users) hiçbir bağı yoktur. */
class AdminUser extends Authenticatable
{
    protected $fillable = ['name', 'email', 'password', 'is_active'];

    protected $hidden = ['password'];

    // Yeni hesap varsayılan olarak aktif (veritabanındaki varsayılanla aynı)
    protected $attributes = ['is_active' => true];

    // Panelde "beni hatırla" yok
    protected $rememberTokenName = '';

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }
}
