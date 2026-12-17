<?php

return [
    // Müşteri alt alan adlarının bağlı olduğu ana alan adı.
    // Yerelde Herd ile: platform.test (abc.platform.test), canlıda: webtymize.com (abc.webtymize.com)
    'domain' => env('PLATFORM_DOMAIN', 'platform.test'),

    // Webtymize yönetim paneli: panel.<domain>
    'panel_subdomain' => env('PLATFORM_PANEL_SUBDOMAIN', 'panel'),

    // Firmaların alamayacağı alt alan adları (şirketin kendi servisleri ve teknik adresler)
    'reserved_subdomains' => [
        'www', 'panel', 'api', 'admin', 'app', 'mail', 'smtp', 'ftp', 'cdn', 'static', 'assets',
        'interview', 'portal', 'pass', 'academy', 'hrm', 'crm', 'sign', 'cool', 'kb', 'destek',
        'blog', 'docs', 'status', 'test', 'demo', 'staging', 'dev',
    ],
];
