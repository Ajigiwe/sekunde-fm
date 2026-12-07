<?php
declare(strict_types=1);

namespace App\Models;

/**
 * Readiness checks for the host. Answers, from inside the running site, the questions
 * that decide whether the deploy engine and the app can work here at all.
 */
final class Environment
{
    /** @return array<int, array{label:string, ok:bool, detail:string, fix:?string}> */
    public static function checks(): array
    {
        $out = [];

        $out[] = self::row(
            'PHP version',
            version_compare(PHP_VERSION, '8.1.0', '>='),
            PHP_VERSION,
            'The host needs PHP 8.1 or newer.'
        );

        foreach (['pdo_mysql', 'curl', 'zip', 'gd', 'mbstring', 'json'] as $ext) {
            $out[] = self::row(
                'Extension: ' . $ext,
                extension_loaded($ext),
                extension_loaded($ext) ? 'loaded' : 'missing',
                'Ask the host to enable ' . $ext . '; the app or its deploys need it.'
            );
        }

        $out[] = self::row(
            'Storage writable',
            is_writable(SEK_ROOT . '/storage'),
            is_writable(SEK_ROOT . '/storage') ? 'yes' : 'no',
            'chmod storage/ to 775 (or 755 owned by the PHP user).'
        );
        $out[] = self::row(
            'Uploads writable',
            is_writable(SEK_PUBLIC . '/uploads'),
            is_writable(SEK_PUBLIC . '/uploads') ? 'yes' : 'no',
            'chmod public/uploads/ to 775.'
        );
        $out[] = self::row(
            'Database reachable',
            self::dbOk(),
            self::dbOk() ? 'connected' : 'failed',
            'Check the credentials in app/config.php.'
        );
        $out[] = self::row(
            'Config is not the example',
            (string) config('site.base_url') !== 'https://example.com',
            (string) config('site.base_url'),
            'Copy app/config.staging.example.php to app/config.php and fill it in.'
        );
        $out[] = self::row(
            'Debug matches the environment',
            config('site.env') !== 'production' || config('site.debug') === false,
            config('site.env') . ', debug=' . (config('site.debug') ? 'on' : 'off'),
            'Turn site.debug off before this becomes the public site.'
        );
        $out[] = self::row(
            'HTTPS',
            (($_SERVER['HTTPS'] ?? '') === 'on') || str_starts_with((string) config('site.base_url'), 'https://'),
            (string) config('site.base_url'),
            'Serve the site over HTTPS so the admin session cookie is marked Secure.'
        );
        $out[] = self::row(
            'Outbound HTTPS to GitHub',
            self::githubReachable(),
            self::githubReachable() ? 'reachable' : 'blocked',
            'If this fails, deploys from the admin cannot work; fall back to FTPS uploads.'
        );
        $out[] = self::row(
            'Zip archive support',
            class_exists(\ZipArchive::class),
            class_exists(\ZipArchive::class) ? 'yes' : 'no',
            'Backups, media and deploys all depend on the zip extension.'
        );

        return $out;
    }

    private static function row(string $label, bool $ok, string $detail, ?string $fix): array
    {
        return ['label' => $label, 'ok' => $ok, 'detail' => $detail, 'fix' => $ok ? null : $fix];
    }

    private static function dbOk(): bool
    {
        try {
            return (bool) db()->query('SELECT 1')->fetchColumn();
        } catch (\Throwable) {
            return false;
        }
    }

    private static function githubReachable(): bool
    {
        static $ok = null;
        if ($ok !== null) {
            return $ok;
        }
        if (!function_exists('curl_init')) {
            return $ok = false;
        }
        $ch = curl_init('https://api.github.com/rate_limit');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_USERAGENT      => 'sekunde-fm-deploy-preflight',
        ]);
        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $ok = ($status >= 200 && $status < 400);
    }
}
