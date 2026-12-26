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

    /** Üst çubuk görünümü: both | logo | text. Logo yoksa metin gösterilir. */
    public function brandDisplay(): string
    {
        $mode = $this->theme['brand_display'] ?? 'both';
        $mode = array_key_exists($mode, Theme::BRAND_DISPLAYS) ? $mode : 'both';

        return $mode !== 'text' && ! $this->logoPath() ? 'text' : $mode;
    }

    /** Üst çubukta logonun yanında görünen metin (boşsa firma adı). */
    public function brandText(): string
    {
        $text = trim((string) ($this->theme['brand_text'] ?? ''));

        return $text !== '' ? $text : (string) $this->name;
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

    /** Ürün adresi (ör. https://hrm.webtymize.com); firmanın kendi alt alan adı yerine ürün alt alan adı kullanılır. */
    public function productUrl(string $productHost, string $path = '/'): string
    {
        $app = parse_url((string) config('app.url'));
        $scheme = $app['scheme'] ?? 'https';
        $port = isset($app['port']) ? ':'.$app['port'] : '';

        return $scheme.'://'.$productHost.'.'.config('platform.domain').$port.'/'.ltrim($path, '/');
    }
}
