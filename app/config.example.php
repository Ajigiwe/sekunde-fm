<?php
/**
 * Copy this file to app/config.php and fill in the values for THIS machine.
 * app/config.php is git-ignored on purpose: it holds credentials and is
 * never deployed, so a pull can never overwrite the live database settings.
 */

declare(strict_types=1);

return [
    'db' => [
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'name'     => 'sekundefm_dev',
        'user'     => 'root',
        'password' => '',
        'charset'  => 'utf8mb4',
    ],
    'site' => [
        // Local XAMPP URL; becomes https://sekundefm.com on the server
        'base_url'  => 'https://example.com',
        'env'       => 'production',   // local | staging | production
        'debug'     => false,
        'timezone'  => 'Africa/Accra',
        'cache_enabled' => true,
        'cache_ttl' => 120,   // seconds; LiteSpeed handles longer in production
        'ip_salt'   => 'generate-a-long-random-value-per-deployment',
    ],
    'paths' => [
        'public'  => dirname(__DIR__) . '/public',   // 'public_html' on cPanel
        'storage' => dirname(__DIR__) . '/storage',
        'uploads' => __DIR__ . '/../public/uploads',
    ],
];
