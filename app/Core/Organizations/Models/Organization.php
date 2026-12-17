<?php

namespace App\Core\Organizations\Models;

use Illuminate\Database\Eloquent\Model;

class Organization extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = ['name', 'subdomain', 'status', 'user_capacity', 'theme', 'settings'];

    protected function casts(): array
    {
        return [
            'theme' => 'array',
            'settings' => 'array',
            'user_capacity' => 'integer',
        ];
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
