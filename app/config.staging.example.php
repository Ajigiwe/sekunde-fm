<?php
/**
 * Staging configuration — copy to app/config.php ON THE STAGING SERVER only.
 *
 * Never copy this file to production or to your local machine: the values below
 * describe presslay.sekundefm.com. Production uses its own values.
 */

declare(strict_types=1);

return [
    'db' => [
        'host'     => 'localhost',
        'port'     => 3306,
        'name'     => 'sekunde_presslay',      // <- the database you create in cPanel
        'user'     => 'sekunde_presslay',      // <- the MySQL user you create
        'password' => 'CHANGEME',              // <- that user's password
        'charset'  => 'utf8mb4',
    ],
    'site' => [
        'base_url'  => 'https://presslay.sekundefm.com',
        'env'       => 'staging',
        /* Leave debug ON while we test: a stack trace is what tells us a rewrite or
           extension is missing. Switch it to false before this ever becomes production. */
        'debug'     => true,
        'timezone'  => 'Africa/Accra',
        'cache_enabled' => true,
        'cache_ttl' => 120,
        'ip_salt'   => 'CHANGEME-generate-32-random-chars',
    ],
    'paths' => [
        /* cPanel names the document root public_html, not public */
        'public'  => dirname(__DIR__) . '/public_html',
        'storage' => dirname(__DIR__) . '/storage',
        'uploads' => __DIR__ . '/../public/uploads',
    ],
];
