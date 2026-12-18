<?php

namespace App\Core\Organizations\Models;

use App\Core\Organizations\Theme;
use Illuminate\Database\Eloquent\Model;

class Organization extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = ['name', 'subdomain', 'status', 'user_capacity', 'storage_mb', 'theme', 'settings'];

    // Veritabanındaki varsayılanlarla aynı (yeni kayıt kaydedilmeden önce de doğru değerler okunsun)
    protected $attributes = ['storage_mb' => 2048, 'status' => self::STATUS_ACTIVE];

    protected function casts(): array
    {
        return [
            'theme' => 'array',
            'settings' => 'array',
            'user_capacity' => 'integer',
            'storage_mb' => 'integer',
        ];
    }

    /** Temadan gelen renkler: ['primary' => '#…', 'accent' => '#…'] */
    public function themeColors(): array
    {
        return Theme::colors($this->theme);
    }

    /** Yüklenmiş logonun disk yolu (yoksa null). */
    public function logoPath(): ?string
    {
        return $this->theme['logo_path'] ?? null;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /** Firmanın tam adresi, ör. https://abc.webtymize.com (yerelde APP_URL'deki port da eklenir: :8000) */
    public function url(string $path = '/'): string
    {
        $app = parse_url((string) config('app.url'));
        $scheme = $app['scheme'] ?? 'https';
        $port = isset($app['port']) ? ':'.$app['port'] : '';

        return $scheme.'://'.$this->subdomain.'.'.config('platform.domain').$port.'/'.ltrim($path, '/');
    }
}
