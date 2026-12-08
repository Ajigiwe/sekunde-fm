<?php
declare(strict_types=1);

namespace App\Models;

use RuntimeException;
use ZipArchive;

/**
 * Deploy engine: pulls a commit's zipball from GitHub over HTTPS and writes it over
 * the application, with no shell access and no cPanel. The host only needs PHP,
 * curl and the zip extension — which it already has.
 *
 * Three rules keep this from being a foot-gun:
 *   1. A snapshot of the current code is taken before anything is overwritten.
 *   2. Per-machine and user data are never touched: app/config.php, public/uploads,
 *      storage, .git.
 *   3. Every run is logged and reversible from the same screen.
 */
final class Deploy
{
    /** Never deployed: credentials, media, runtime state. */
    private const PROTECTED = [
        'app/config.php',
        'app/config.local.php',
    ];

    private const PROTECTED_PREFIXES = [
        'public/uploads/',
        'storage/',
        'docs/screens/',   // local working screenshots, git-ignored, must survive a deploy
        '.git/',
    ];

    private const DEPLOYABLE_PREFIXES = ['app/', 'public/', 'tools/', 'docs/'];

    /** Entries that travel from public/ to the document root. */
    private const PUBLIC_ENTRIES = ['index.php', '.htaccess', 'favicon.ico', 'robots.txt', 'assets', 'uploads'];

    private const DEPLOYABLE_FILES = ['README.md', '.gitignore', '.gitattributes'];

    private const STATE_FILE = 'storage/deploy-state.json';

    private const KEEP_SNAPSHOTS = 6;

    /* ---------- configuration ---------- */

    public static function config(): array
    {
        return [
            'repo'    => (string) (Setting::get('deploy_repo') ?: 'Ajigiwe/sekunde-fm'),
            'branch'  => (string) (Setting::get('deploy_branch') ?: 'main'),
            'token'   => (string) (Setting::get('deploy_token') ?: ''),
            'enabled' => Setting::get('deploy_enabled', '1') === '1',
        ];
    }

    public static function state(): array
    {
        $file = SEK_ROOT . '/' . self::STATE_FILE;
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        return is_array($data) ? $data : ['sha' => '', 'branch' => '', 'deployed_at' => null, 'snapshot' => null];
    }

    private static function saveState(array $state): void
    {
        @file_put_contents(SEK_ROOT . '/' . self::STATE_FILE, (string) json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /* ---------- GitHub ---------- */

    /** @return array{ok:bool,sha?:string,message?:string,author?:string,date?:string,error?:string} */
    public static function remoteHead(): array
    {
        $cfg = self::config();
        if ($cfg['repo'] === '' || !preg_match('#^[A-Za-z0-9._-]+/[A-Za-z0-9._-]+$#', $cfg['repo'])) {
            return ['ok' => false, 'error' => 'Set the repository as owner/name, for example Ajigiwe/sekunde-fm.'];
        }
        /* cache-buster: api.github.com sits behind a CDN that can serve a stale head for ~60s,
           which would let us deploy a commit that has already been superseded. */
        $url = sprintf('https://api.github.com/repos/%s/commits/%s?x=%d', $cfg['repo'], rawurlencode($cfg['branch']), time());
        $res = self::http('GET', $url);
        if (!$res['ok']) {
            return ['ok' => false, 'error' => $res['error']];
        }
        $json = json_decode($res['body'], true);
        if (!is_array($json) || empty($json['sha'])) {
            $hint = is_array($json) && isset($json['message']) ? (string) $json['message'] : 'unexpected response';
            return ['ok' => false, 'error' => 'GitHub said: ' . $hint];
        }
        return [
            'ok'      => true,
            'sha'     => (string) $json['sha'],
            'message' => trim((string) ($json['commit']['message'] ?? '')),
            'author'  => (string) ($json['commit']['author']['name'] ?? ''),
            'date'    => (string) ($json['commit']['author']['date'] ?? ''),
        ];
    }

    /** @return array{ok:bool,status:int,body:string,error?:string} */
    private static function http(string $method, string $url): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'The PHP curl extension is not available on this server.'];
        }
        $cfg = self::config();
        $headers = [
            'Accept: application/vnd.github+json',
            'User-Agent: sekunde-fm-deploy',
        ];
        if ($cfg['token'] !== '') {
            $headers[] = 'Authorization: Bearer ' . $cfg['token'];
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_TIMEOUT        => 120,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        if ($method === 'HEAD') {
            curl_setopt($ch, CURLOPT_NOBODY, true);
        }
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            return ['ok' => false, 'status' => $status, 'body' => '', 'error' => 'Could not reach GitHub: ' . $err];
        }
        if ($status === 404) {
            return ['ok' => false, 'status' => $status, 'body' => (string) $body,
                    'error' => 'Repository or branch not found. A private repository needs a token.'];
        }
        if ($status === 401 || $status === 403) {
            return ['ok' => false, 'status' => $status, 'body' => (string) $body,
                    'error' => 'GitHub refused the request (HTTP ' . $status . '). Check the token and its permissions.'];
        }
        if ($status < 200 || $status >= 300) {
            return ['ok' => false, 'status' => $status, 'body' => (string) $body,
                    'error' => 'GitHub returned HTTP ' . $status . '.'];
        }
        return ['ok' => true, 'status' => $status, 'body' => (string) $body];
    }

    /* ---------- deploy ---------- */

    /**
     * Download the commit and write it over the application.
     *
     * @return array{ok:bool,sha?:string,files?:array{written:int,deleted:int},snapshot?:string,error?:string}
     */
    public static function run(?int $actorId = null, bool $forceSameSha = false, ?string $expectSha = null): array
    {
        $cfg = self::config();
        if (!$cfg['enabled']) {
            return ['ok' => false, 'error' => 'Deploys are switched off in settings.'];
        }
        if (!class_exists(ZipArchive::class)) {
            return ['ok' => false, 'error' => 'The PHP zip extension is not installed on this server.'];
        }
        @set_time_limit(900);

        $lock = SEK_ROOT . '/storage/deploy.lock';
        $fh = @fopen($lock, 'c');
        if ($fh === false || !flock($fh, LOCK_EX | LOCK_NB)) {
            return ['ok' => false, 'error' => 'Another deploy is already running. Wait for it to finish.'];
        }
        try {
            return self::runLocked($cfg, $actorId, $forceSameSha, $expectSha);
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    private static function runLocked(array $cfg, ?int $actorId, bool $forceSameSha, ?string $expectSha): array
    {
        $head = self::remoteHead();
        if (!$head['ok']) {
            return ['ok' => false, 'error' => $head['error'] ?? 'Could not read the remote branch.'];
        }
        $sha = (string) $head['sha'];
        /* Accept an abbreviated SHA (people paste the first 7-8 characters): only a
           full mismatch means the branch really moved. */
        if ($expectSha !== null && $expectSha !== '') {
            $expected = strtolower($expectSha);
            $actual = strtolower($sha);
            if (!str_starts_with($actual, $expected) && !str_starts_with($expected, $actual)) {
                return ['ok' => false, 'error' => 'The branch moved while you were looking at it (now ' . substr($sha, 0, 8)
                . '). Press "Check GitHub for updates" and deploy again so you know what is going live.'];
            }
        }
        $state = self::state();
        if (!$forceSameSha && ($state['sha'] ?? '') === $sha) {
            return ['ok' => false, 'error' => 'The live copy is already at ' . substr($sha, 0, 8) . '. Nothing to deploy.'];
        }

        $zipPath = SEK_ROOT . '/storage/tmp/deploy-' . $sha . '.zip';
        $download = self::http('GET', sprintf('https://api.github.com/repos/%s/zipball/%s', $cfg['repo'], $sha));
        if (!$download['ok']) {
            return ['ok' => false, 'error' => $download['error'] ?? 'The download failed.'];
        }
        if (!is_dir(dirname($zipPath))) {
            @mkdir(dirname($zipPath), 0775, true);
        }
        if (file_put_contents($zipPath, $download['body']) === false || filesize($zipPath) < 1000) {
            return ['ok' => false, 'error' => 'Could not save the downloaded archive.'];
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return ['ok' => false, 'error' => 'The downloaded archive could not be opened.'];
        }
        $root = self::archiveRoot($zip);
        if ($root === null) {
            $zip->close();
            return ['ok' => false, 'error' => 'The archive has an unexpected layout (no single root folder).'];
        }
        foreach (['public/index.php', 'app/bootstrap.php', 'app/router.php'] as $required) {
            if ($zip->locateName($root . $required) === false) {
                $zip->close();
                return ['ok' => false, 'error' => 'The archive is missing ' . $required . ', so it was not applied.'];
            }
        }

        /* 1. snapshot what is about to be overwritten */
        $snapshot = self::snapshot($sha);
        if ($snapshot === null) {
            $zip->close();
            return ['ok' => false, 'error' => 'Could not take a snapshot of the current code, so nothing was deployed.'];
        }

        /* 2. write the files, skipping everything protected */
        $extractTo = SEK_ROOT . '/storage/tmp/deploy-' . $sha;
        self::rrmdir($extractTo);
        @mkdir($extractTo, 0775, true);
        $zip->extractTo($extractTo);
        $zip->close();

        $written = 0;
        $deleted = 0;
        $incoming = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($extractTo . '/' . $root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($extractTo . '/' . $root)));
            if (!self::deployable($rel)) {
                continue;
            }
            $incoming[$rel] = true;
            $dest = self::destPath($rel);
            if (!is_dir(dirname($dest))) {
                @mkdir(dirname($dest), 0775, true);
            }
            if (@copy($file->getPathname(), $dest)) {
                $written++;
            }
        }

        /* 3. remove files that the new commit deleted (only inside deployable trees) */
        foreach (self::localFiles() as $rel) {
            if (isset($incoming[$rel])) {
                continue;
            }
            if (@unlink(self::destPath($rel))) {
                $deleted++;
            }
        }

        self::rrmdir($extractTo);
        @unlink($zipPath);

        cache_flush();
        self::saveState([
            'sha'         => $sha,
            'branch'      => $cfg['branch'],
            'deployed_at' => gmdate('c'),
            'snapshot'    => $snapshot,
            'message'     => $head['message'] ?? '',
        ]);
        self::log($sha, $cfg['branch'], $actorId, $written, $snapshot, 'ok', 'Deployed ' . substr($sha, 0, 8));
        self::pruneSnapshots();

        return ['ok' => true, 'sha' => $sha, 'files' => ['written' => $written, 'deleted' => $deleted],
                'snapshot' => $snapshot, 'message' => $head['message'] ?? ''];
    }

    /** Roll the code back to the snapshot taken before the last deploy. */
    public static function rollback(?int $actorId = null): array
    {
        $state = self::state();
        $snapshot = (string) ($state['snapshot'] ?? '');
        $path = $snapshot !== '' ? SEK_ROOT . '/storage/releases/' . basename($snapshot) : '';
        if ($path === '' || !is_file($path)) {
            return ['ok' => false, 'error' => 'There is no snapshot to roll back to.'];
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            return ['ok' => false, 'error' => 'The snapshot could not be opened.'];
        }
        $restored = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = (string) $zip->getNameIndex($i);
            if (!self::deployable($entry) || str_contains($entry, '..')) {
                continue;
            }
            $dest = self::destPath($entry);
            if (!is_dir(dirname($dest))) {
                @mkdir(dirname($dest), 0775, true);
            }
            $stream = $zip->getStream($entry);
            if ($stream !== false) {
                file_put_contents($dest, stream_get_contents($stream));
                fclose($stream);
                $restored++;
            }
        }
        $zip->close();
        cache_flush();
        self::saveState(['sha' => '', 'branch' => (string) self::config()['branch'],
                         'deployed_at' => gmdate('c'), 'snapshot' => null,
                         'message' => 'rolled back to ' . basename($path)]);
        self::log((string) ($state['sha'] ?? ''), (string) self::config()['branch'], $actorId, $restored,
                  basename($path), 'rolled_back', 'Rolled back ' . $restored . ' files');
        return ['ok' => true, 'files' => $restored, 'snapshot' => basename($path)];
    }

    /* ---------- helpers ---------- */

    private static function deployable(string $rel): bool
    {
        $rel = ltrim(str_replace('\\', '/', $rel), '/');
        if ($rel === '' || str_contains($rel, '..')) {
            return false;
        }
        if (in_array($rel, self::PROTECTED, true)) {
            return false;
        }
        foreach (self::PROTECTED_PREFIXES as $prefix) {
            if (str_starts_with($rel, $prefix)) {
                return false;
            }
        }
        if (in_array($rel, self::DEPLOYABLE_FILES, true)) {
            return true;
        }
        foreach (self::DEPLOYABLE_PREFIXES as $prefix) {
            if (str_starts_with($rel, $prefix)) {
                return true;
            }
        }
        return false;
    }

    /** @return array<int,string> repository-relative files we are allowed to overwrite */
    private static function localFiles(): array
    {
        $out = [];
        $walk = static function (string $base, string $prefix, array &$out): void {
            if (is_file($base)) {
                $out[] = $prefix;
                return;
            }
            if (!is_dir($base)) {
                return;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->isFile()) {
                    $out[] = $prefix . '/' . str_replace('\\', '/', substr($file->getPathname(), strlen($base) + 1));
                }
            }
        };

        foreach (['app', 'tools', 'docs'] as $dir) {
            $walk(rtrim(SEK_ROOT, '/') . '/' . $dir, $dir, $out);
        }
        /* public/ lives at the document root, which in the flat layout IS the
           application root — so enumerate the known public entries rather than
           the whole root, or app/ would be mirrored as public/app/. */
        foreach (self::PUBLIC_ENTRIES as $entry) {
            $walk(rtrim(SEK_PUBLIC, '/') . '/' . $entry, 'public/' . $entry, $out);
        }

        return array_values(array_filter($out, static fn (string $rel): bool => self::deployable($rel)));
    }

    /** Repository path -> the file it becomes on this host. */
    private static function destPath(string $rel): string
    {
        if (str_starts_with($rel, 'public/')) {
            return rtrim(SEK_PUBLIC, '/') . '/' . substr($rel, strlen('public/'));
        }
        return rtrim(SEK_ROOT, '/') . '/' . $rel;
    }

    private static function archiveRoot(ZipArchive $zip): ?string
    {
        $roots = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            $slash = strpos($name, '/');
            if ($slash === false) {
                continue;
            }
            $roots[substr($name, 0, $slash + 1)] = true;
        }
        return count($roots) === 1 ? (string) array_key_first($roots) : null;
    }

    private static function snapshot(string $sha): ?string
    {
        $dir = SEK_ROOT . '/storage/releases';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $name = 'pre-' . substr($sha, 0, 8) . '-' . gmdate('Ymd-His') . '.zip';
        $path = $dir . '/' . $name;
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return null;
        }
        foreach (self::localFiles() as $rel) {
            if ($rel === 'public/uploads' || str_starts_with($rel, 'public/uploads/')) {
                continue;
            }
            $zip->addFile(self::destPath($rel), $rel);
        }
        return $zip->close() ? $name : null;
    }

    private static function pruneSnapshots(): void
    {
        $files = glob(SEK_ROOT . '/storage/releases/pre-*.zip') ?: [];
        usort($files, static fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));
        foreach (array_slice($files, self::KEEP_SNAPSHOTS) as $old) {
            @unlink($old);
        }
    }

    public static function snapshots(): array
    {
        $out = [];
        foreach (glob(SEK_ROOT . '/storage/releases/pre-*.zip') ?: [] as $path) {
            $out[] = ['name' => basename($path), 'size' => (int) @filesize($path), 'when' => (int) @filemtime($path)];
        }
        usort($out, static fn (array $a, array $b): int => $b['when'] <=> $a['when']);
        return $out;
    }

    public static function history(int $limit = 10): array
    {
        try {
            $stmt = db()->prepare('SELECT d.*, u.name AS actor FROM deploys d LEFT JOIN users u ON u.id = d.actor_id
                                   ORDER BY d.id DESC LIMIT :lim');
            $stmt->bindValue(':lim', $limit, \PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll();
        } catch (\Throwable) {
            return [];
        }
    }

    private static function log(string $sha, string $branch, ?int $actor, int $files, ?string $snapshot, string $status, string $note): void
    {
        try {
            db()->prepare('INSERT INTO deploys (sha, branch, actor_id, status, files, snapshot, note)
                           VALUES (:s, :b, :a, :st, :f, :sn, :n)')
                ->execute([':s' => $sha, ':b' => $branch, ':a' => $actor, ':st' => $status,
                           ':f' => $files, ':sn' => $snapshot, ':n' => substr($note, 0, 255)]);
        } catch (\Throwable $e) {
            error_log('deploy log failed: ' . $e->getMessage());
        }
    }

    private static function rrmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $file) {
            $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
        }
        @rmdir($dir);
    }
}
