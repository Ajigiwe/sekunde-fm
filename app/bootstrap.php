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

/* Simple PSR-4-ish autoloader: App\Models\Post -> app/models/Post.php.
   Directory segments are lowercased, but the FILE name keeps its capitals: the
   host's filesystem is case-sensitive, so "homeController.php" would not be found. */
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $parts = explode('\\', $relative);
    $file = (string) array_pop($parts);
    $dir = implode('/', array_map('strtolower', $parts));

    /* The host's filesystem is case-sensitive, and the project mixes conventions:
       class files keep capitals (HomeController.php) while a few root files are
       lowercase (router.php). Try the spellings rather than guessing one. */
    $names = array_values(array_unique([$file, lcfirst($file), strtolower($file)]));
    $candidates = [];
    foreach ($names as $name) {
        $candidates[] = SEK_APP . ($dir !== '' ? '/' . $dir : '') . '/' . $name . '.php';
        $candidates[] = SEK_APP . '/models/' . $name . '.php';
    }
    foreach ($candidates as $path) {
        if (is_file($path)) {
            require $path;
            return;
        }
    }
});

require SEK_APP . '/db.php';
require SEK_APP . '/helpers.php';
require_once SEK_APP . '/cache.php';

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    /* Story bodies are sanitised, but a CSP is the belt to that braces: even an
       unknown injection vector cannot load or run script from here. */
    header(
        "Content-Security-Policy: default-src 'self'; "
        . "script-src 'self' 'nonce-" . csp_nonce() . "'; "
        . "style-src 'self' 'unsafe-inline'; img-src 'self' data: https:; "
        . "font-src 'self'; connect-src 'self'; media-src 'self' https:; "
        . "frame-src 'none'; object-src 'none'; base-uri 'self'; "
        . "form-action 'self'; frame-ancestors 'self'"
    );
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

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
