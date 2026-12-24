<?php

namespace Modules\Hrm\Support;

/** Webhook adresi güvenliği: yalnızca genel internetteki https adresleri (iç ağa istek atılmasını önler). */
final class WebhookUrl
{
    /** Testlerde DNS yerine kullanılır: fn (string $host): array|false */
    public static $resolver = null;

    public static function validate(string $url): ?string
    {
        $p = parse_url($url);
        if ($p === false || ! isset($p['scheme'], $p['host'])) {
            return 'Geçerli bir adres girin (https://…).';
        }
        if (strtolower($p['scheme']) !== 'https') {
            return 'Adres https:// ile başlamalı.';
        }
        if (isset($p['user']) || isset($p['pass'])) {
            return 'Adreste kullanıcı adı ve parola olamaz.';
        }
        if (isset($p['port']) && (int) $p['port'] !== 443) {
            return 'Yalnızca 443 numaralı bağlantı noktası desteklenir.';
        }

        $host = strtolower(trim($p['host'], '[]'));
        if ($host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal') || str_ends_with($host, '.localhost')) {
            return 'Bu adres kullanılamaz.';
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false && ! self::publicIp($host)) {
            return 'İç ağ adresleri kullanılamaz.';
        }

        return null;
    }

    /** Alan adını çözer ve yalnızca genel IP'leri döndürür; yoksa null. */
    public static function resolvePublic(string $url): ?string
    {
        $host = strtolower(trim((string) parse_url($url, PHP_URL_HOST), '[]'));
        if ($host === '') {
            return null;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return self::publicIp($host) ? $host : null;
        }

        $ips = self::$resolver ? (self::$resolver)($host) : @gethostbynamel($host);
        if (! is_array($ips) || $ips === []) {
            return null;
        }
        foreach ($ips as $ip) {
            if (! self::publicIp($ip)) {
                return null;
            }
        }

        return $ips[0];
    }

    private static function publicIp(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }
}
