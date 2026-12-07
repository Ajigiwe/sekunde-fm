<?php
declare(strict_types=1);

/**
 * Mirror the application to the staging host over FTPS.
 *
 * Reads connection details from storage/staging-ftp.json (git-ignored):
 *   { "host": "...", "port": 21, "user": "...", "pass": "...", "root": "/presslay.sekundefm.com" }
 *
 * Usage:
 *   php tools/upload_staging.php --dry-run     list what would be sent, change nothing
 *   php tools/upload_staging.php               send it
 *   php tools/upload_staging.php --only=app    limit to one top-level folder
 *
 * Never uploads: storage/backups, storage/releases, storage/tmp, local media under
 * public/uploads/2026 (the host converts the originals itself), or the local config.
 * app/config.staging.php is uploaded as app/config.php.
 */

require __DIR__ . '/../app/bootstrap.php';

$dry = in_array('--dry-run', $argv, true);
$only = null;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--only=')) {
        $only = substr($arg, 7);
    }
}

$cfgFile = SEK_ROOT . '/storage/staging-ftp.json';
$localConfig = SEK_APP . '/config.staging.php';
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--ftp=')) {
        $cfgFile = SEK_ROOT . '/' . ltrim(substr($arg, 6), '/');
    }
    if (str_starts_with($arg, '--config=')) {
        $localConfig = SEK_APP . '/' . ltrim(substr($arg, 9), '/');
    }
}
if (!is_file($cfgFile)) {
    fwrite(STDERR, 'Missing ' . basename($cfgFile) . " with host/port/user/pass/root.\n");
    exit(1);
}
$cfg = json_decode((string) file_get_contents($cfgFile), true);
foreach (['host', 'user', 'pass', 'root'] as $key) {
    if (empty($cfg[$key])) {
        fwrite(STDERR, "storage/staging-ftp.json is missing \"{$key}\".\n");
        exit(1);
    }
}
$cfg += ['port' => 21, 'public_dir' => 'public_html'];   /* cPanel names the web root public_html */

/* what goes up, and where it lands */
$map = [
    'app'                 => 'app',
    'public'              => (string) $cfg['public_dir'],
    'tools'               => 'tools',
    'README.md'           => 'README.md',
    'storage/.htaccess'   => 'storage/.htaccess',
];
if ($only !== null) {
    $map = array_intersect_key($map, [$only => true]);
}

$skip = static function (string $rel): bool {
    foreach (['app/config.php', 'app/config.local.php', 'app/config.staging.php', 'app/config.production.php'] as $protected) {
        if ($rel === $protected) {
            return true;
        }
    }
    if (preg_match('#^public/uploads/(2026|2025|2024)/#', $rel)) {
        return true;                        /* generated on the host from the originals */
    }
    if (str_starts_with($rel, 'storage/backups/') || str_starts_with($rel, 'storage/releases/')
        || str_starts_with($rel, 'storage/tmp/') || str_starts_with($rel, 'storage/cache/')) {
        return true;
    }
    if (str_ends_with($rel, '.bak') || str_contains($rel, '.bak-')) {
        return true;
    }
    return false;
};

$files = [];
foreach ($map as $local => $remote) {
    $abs = SEK_ROOT . '/' . $local;
    if (is_file($abs)) {
        if (!$skip($local)) {
            $files[$local] = $remote;
        }
        continue;
    }
    if (!is_dir($abs)) {
        continue;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($abs, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $rel = str_replace('\\', '/', substr($file->getPathname(), strlen(SEK_ROOT) + 1));
        if ($skip($rel)) {
            continue;
        }
        if (str_starts_with($rel, 'public/')) {
            $base = (string) $cfg['public_dir'];
            $files[$rel] = ($base === '.' || $base === '')
                ? substr($rel, strlen('public/'))
                : rtrim($base, '/') . substr($rel, strlen('public'));
        } else {
            $files[$rel] = $rel;      /* the tree keeps its shape on the host */
        }
    }
}

/* the staging config takes the place of config.php on the host */
if (is_file($localConfig) && ($only === null || $only === 'app')) {
    $files['app/' . basename($localConfig)] = 'app/config.php';
}

printf("  %d files, %.1f KB to upload to %s%s\n", count($files),
    array_sum(array_map(static fn (string $p): int => (int) @filesize(SEK_ROOT . '/' . $p), array_keys($files))) / 1024,
    $cfg['host'], $cfg['root']);

$listAll = in_array('--list', $argv, true);
if ($dry) {
    foreach ($listAll ? $files : array_slice($files, 0, 12, true) as $local => $remote) {
        printf("    %-52s -> %s\n", $local, $remote);
    }
    if (count($files) > 12) {
        printf("    … %d more\n", count($files) - 12);
    }
    echo "  dry run: nothing sent\n";
    exit(0);
}

$conn = @ftp_ssl_connect($cfg['host'], (int) $cfg['port'], 25);
if (!$conn) {
    $conn = @ftp_connect($cfg['host'], (int) $cfg['port'], 25);      /* some hosts disable explicit FTPS */
    if (!$conn) {
        fwrite(STDERR, "Could not connect to {$cfg['host']}:{$cfg['port']}.\n");
        exit(1);
    }
    echo "  note: TLS unavailable, fell back to plain FTP\n";
}
if (!@ftp_login($conn, (string) $cfg['user'], (string) $cfg['pass'])) {
    fwrite(STDERR, "Login failed for {$cfg['user']}.\n");
    exit(1);
}
ftp_pasv($conn, true);

$ensureDir = static function ($conn, string $path): void {
    $parts = array_filter(explode('/', $path));
    $walk = '';
    foreach ($parts as $part) {
        $walk .= '/' . $part;
        @ftp_mkdir($conn, $walk);
    }
};
$ensureDir($conn, (string) $cfg['root']);
$webRoot = in_array((string) $cfg['public_dir'], ['.', ''], true) ? '' : '/' . trim((string) $cfg['public_dir'], '/');
$ensureDir($conn, rtrim((string) $cfg['root'], '/') . $webRoot . '/uploads');

$sent = 0;
$failed = [];
foreach ($files as $local => $remote) {
    $abs = SEK_ROOT . '/' . $local;
    $target = rtrim((string) $cfg['root'], '/') . '/' . $remote;
    $ensureDir($conn, dirname($target));
    if (@ftp_put($conn, $target, $abs, FTP_BINARY)) {
        $sent++;
        if ($sent % 25 === 0) {
            echo "    … {$sent}/" . count($files) . "\n";
        }
    } else {
        $failed[] = $local;
    }
}
ftp_close($conn);

printf("\n  uploaded %d/%d files\n", $sent, count($files));
if ($failed) {
    echo "  failed:\n";
    foreach (array_slice($failed, 0, 10) as $f) {
        echo "    " . $f . "\n";
    }
    exit(1);
}
