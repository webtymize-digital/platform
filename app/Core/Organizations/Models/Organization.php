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

    /** Firmanın tam adresi, ör. https://abc.webtymize.com */
    public function url(string $path = '/'): string
    {
        $scheme = parse_url(config('app.url'), PHP_URL_SCHEME) ?: 'https';

        return $scheme.'://'.$this->subdomain.'.'.config('platform.domain').'/'.ltrim($path, '/');
    }
}
