<?php

namespace App\Core\Organizations;

/**
 * Firma teması: hazır renk paketleri ve okunurluk (kontrast) kontrolü.
 * Renkler sayfaya yalnızca CSS değişkeni olarak girer; müşteri kendi CSS'ini yükleyemez.
 */
class Theme
{
    public const DEFAULT_PRESET = 'webtymize';

    public const PRESETS = [
        'webtymize' => ['name' => 'Webtymize', 'primary' => '#201F5B', 'accent' => '#F26228'],
        'okyanus' => ['name' => 'Okyanus', 'primary' => '#0B3C5D', 'accent' => '#1D7874'],
        'orman' => ['name' => 'Orman', 'primary' => '#1B4332', 'accent' => '#B5651D'],
        'grafit' => ['name' => 'Grafit', 'primary' => '#1F2937', 'accent' => '#DC2626'],
    ];

    /** Beyaz yazının okunabilmesi için asgari kontrast (WCAG): ana renk 4.5, vurgu (kalın buton yazısı) 3.0 */
    public const MIN_CONTRAST_PRIMARY = 4.5;
    public const MIN_CONTRAST_ACCENT = 3.0;

    /** Kayıtlı temadan kullanılacak renkler (eksik/bozuksa varsayılan). */
    public static function colors(?array $theme): array
    {
        $preset = $theme['preset'] ?? self::DEFAULT_PRESET;

        if ($preset === 'custom' && self::isHex($theme['primary'] ?? null) && self::isHex($theme['accent'] ?? null)) {
            return ['primary' => strtoupper($theme['primary']), 'accent' => strtoupper($theme['accent'])];
        }

        $p = self::PRESETS[$preset] ?? self::PRESETS[self::DEFAULT_PRESET];

        return ['primary' => $p['primary'], 'accent' => $p['accent']];
    }

    public static function isHex(?string $value): bool
    {
        return is_string($value) && preg_match('/^#[0-9A-Fa-f]{6}$/', $value) === 1;
    }

    /** Rengin beyaz yazıyla kontrast oranı (1–21). */
    public static function contrastWithWhite(string $hex): float
    {
        $channel = function (int $v): float {
            $c = $v / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };

        $hex = ltrim($hex, '#');
        [$r, $g, $b] = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
        $luminance = 0.2126 * $channel($r) + 0.7152 * $channel($g) + 0.0722 * $channel($b);

        return (1.05) / ($luminance + 0.05);
    }
}
