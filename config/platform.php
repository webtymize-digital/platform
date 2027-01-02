<?php

return [
    // Müşteri alt alan adlarının bağlı olduğu ana alan adı.
    // Yerelde Herd ile: platform.test (abc.platform.test), canlıda: webtymize.com (abc.webtymize.com)
    'domain' => env('PLATFORM_DOMAIN', 'platform.test'),

    // Webtymize yönetim paneli: panel.<domain>
    'panel_subdomain' => env('PLATFORM_PANEL_SUBDOMAIN', 'panel'),

    // Şirketin kendi ürünlerini "ürün adresi"yle açması: hrm.<domain> → kendi firmamızın İK ürünü.
    // Müşteri gibi ana sayfadan ürün seçmeden doğrudan ürüne girilir; ürünün içeriği müşterilerle aynıdır.
    // own_organization: bu adreslerin bağlı olduğu firmanın alt alan adı. product_hosts: adres → ürün anahtarı.
    'own_organization' => env('PLATFORM_OWN_ORGANIZATION', 'webtymize'),
    // Ürün panellerinin Kullanıcılar sayfasında rolü sabit "Yönetici" görünen ve değiştirilemeyen hesaplar (e-posta).
    'fixed_admin_emails' => array_values(array_filter(array_map('trim', explode(',', strtolower((string) env('PLATFORM_FIXED_ADMINS', 'info@webtymize.com')))))),
    'product_hosts' => [
        'hrm' => 'hrm',
        'crm' => 'crm',
        'projects' => 'projects',
        'kb' => 'projects',
    ],

    // Ürün adreslerinde e-postalarda ve ekranlarda görünen ürün adı
    'product_names' => [
        'hrm' => 'Webtymize HRM',
        'projects' => 'Webtymize Projects',
        'crm' => 'Webtymize CRM',
    ],

    // Firmaların alamayacağı alt alan adları (şirketin kendi servisleri ve teknik adresler)
    'reserved_subdomains' => [
        'www', 'panel', 'api', 'admin', 'app', 'mail', 'smtp', 'ftp', 'cdn', 'static', 'assets',
        'interview', 'portal', 'pass', 'academy', 'hrm', 'projects', 'crm', 'sign', 'cool', 'kb', 'destek',
        'blog', 'docs', 'status', 'test', 'demo', 'staging', 'dev',
    ],

    // Firma isteklerinde veritabanı sorgularının çalıştığı kısıtlı PostgreSQL rolü.
    // Bu rol süper kullanıcı değildir ve tablo sahibi değildir: RLS kuralları ona her zaman uygulanır.
    'tenant_db_role' => env('PLATFORM_TENANT_DB_ROLE', 'platform_app'),
];
