<?php
declare(strict_types=1);

/**
 * Bootstrap: config, constants, error handling, session, autoloading.
 * Included by public/index.php (front) and tools/*.php (CLI).
 */

define('SEK_ROOT', dirname(__DIR__));
define('SEK_APP', __DIR__);

$GLOBALS['sek_config'] = require SEK_APP . '/config.php';

/* The web root is normally <root>/public, but cPanel names it public_html, so the
   config may override it. Everything else (uploads, assets, cache) hangs off this. */
define('SEK_PUBLIC', rtrim((string) ($GLOBALS['sek_config']['paths']['public'] ?? SEK_ROOT . '/public'), '/\\'));

function config(?string $key = null, mixed $default = null): mixed
{
    $cfg = $GLOBALS['sek_config'];
    if ($key === null) {
        return $cfg;
    }
    $value = $cfg;
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

date_default_timezone_set(config('site.timezone', 'Africa/Accra'));
error_reporting(config('site.debug') ? E_ALL : E_ALL & ~E_DEPRECATED);
ini_set('display_errors', config('site.debug') ? '1' : '0');

/* Simple PSR-ish autoloader: App\Models\Post -> app/models/Post.php */
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $relative = preg_replace_callback(
        '/(^|\/)([A-Z])/',
        static fn (array $m): string => $m[1] . strtolower($m[2]),
        $relative
    );
    foreach ([SEK_APP . '/models/' . basename($relative) . '.php',
              SEK_APP . '/' . $relative . '.php'] as $file) {
        if (is_file($file)) {
            require $file;
            return;
        }
    }
});

require SEK_APP . '/db.php';
require SEK_APP . '/helpers.php';
require_once SEK_APP . '/cache.php';

if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => (($_SERVER['HTTPS'] ?? '') === 'on'),
    ]);
    session_name('sek_session');
    session_start();
}

/* Last-resort error handling: never show a stack trace to a reader. */
set_exception_handler(static function (Throwable $e): void {
    error_log('[sekunde] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    if (config('site.debug')) {
        echo '<pre style="font:13px/1.5 monospace;padding:24px;background:#fff;color:#111">';
        echo htmlspecialchars($e->getMessage() . "\n\n" . $e->getTraceAsString(), ENT_QUOTES);
        echo '</pre>';
        return;
    }
    $view = SEK_APP . '/views/errors/generic.php';
    if (is_file($view)) {
        $code = 500;
        $message = 'Something went wrong on our side. Please try again.';
        require $view;
    } else {
        echo 'Something went wrong.';
    }
});
