<?php
declare(strict_types=1);

/**
 * Full content backup of the live WordPress site, taken before the migration
 * goes anywhere near production.
 *
 * Usage:  php tools/backup_wordpress.php [--with-media]
 *
 * Reads the public WP REST API (no credentials) and writes, per run:
 *   storage/backups/wordpress-YYYY-MM-DD-HHMM/
 *     posts.json pages.json media.json categories.json tags.json users.json
 *     media/…                every original image, if --with-media is passed
 *     manifest.json          counts, byte sizes and sha256 of every artefact
 *   storage/backups/wordpress-YYYY-MM-DD-HHMM.zip
 *
 * Read-only against the live site: it issues GET requests only.
 */

declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

const SITE = 'https://sekundefm.com';
const TYPES = ['posts', 'pages', 'media', 'categories', 'tags', 'users'];
const PER_PAGE = 100;

$withMedia = in_array('--with-media', $argv, true);
$stamp = gmdate('Y-m-d-Hi');
$dir = SEK_ROOT . '/storage/backups/wordpress-' . $stamp;
@mkdir($dir, 0775, true);
@mkdir($dir . '/media', 0775, true);

function api(string $path, int $page = 1): array
{
    $url = SITE . '/wp-json/wp/v2/' . $path . (str_contains($path, '?') ? '&' : '?') . 'page=' . $page . '&per_page=' . PER_PAGE;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_TIMEOUT        => 90,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT      => 'SekundeFM-ContentBackup/1.0',
    ]);
    $raw = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    $headers = substr($raw, 0, $headerSize);
    $body = substr($raw, $headerSize);
    $total = 0;
    if (preg_match('/x-wp-total:\s*(\d+)/i', $headers, $m)) {
        $total = (int) $m[1];
    }
    $json = json_decode($body, true);
    return ['status' => $status, 'total' => $total, 'items' => is_array($json) ? $json : []];
}

function download(string $url, string $dest): bool
{
    $ch = curl_init($url);
    $fh = fopen($dest, 'wb');
    curl_setopt_array($ch, [
        CURLOPT_FILE           => $fh,
        CURLOPT_TIMEOUT        => 120,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT      => 'SekundeFM-ContentBackup/1.0',
    ]);
    $ok = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    fclose($fh);
    if (!$ok || $status !== 200 || filesize($dest) === 0) {
        @unlink($dest);
        return false;
    }
    return true;
}

$manifest = ['site' => SITE, 'taken_at' => gmdate('c'), 'types' => [], 'media' => ['requested' => 0, 'saved' => 0, 'failed' => []]];

foreach (TYPES as $type) {
    $all = [];
    $page = 1;
    $total = null;
    do {
        $res = api($type, $page);
        if ($res['status'] === 400) {
            break;            /* asked for a page past the end: that is how WordPress ends a listing */
        }
        if ($res['status'] !== 200) {
            echo "  {$type}: HTTP {$res['status']} on page {$page}\n";
            break;
        }
        $total = $res['total'] ?: $total;
        $all = array_merge($all, $res['items']);
        $page++;
    } while ($res['items'] !== [] && $page <= 60 && ($total === null || count($all) < $total));

    $file = $dir . '/' . $type . '.json';
    file_put_contents($file, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    $manifest['types'][$type] = [
        'reported_total' => (int) $total,
        'saved'          => count($all),
        'bytes'          => filesize($file),
        'sha256'         => hash_file('sha256', $file),
    ];
    printf("  %-11s %3d saved (WordPress reports %d)\n", $type, count($all), (int) $total);
}

if ($withMedia) {
    $media = json_decode((string) file_get_contents($dir . '/media.json'), true) ?: [];
    $manifest['media']['requested'] = count($media);
    echo "  media files: downloading " . count($media) . " originals\n";
    $n = 0;
    foreach ($media as $item) {
        $url = (string) ($item['source_url'] ?? '');
        if ($url === '') {
            continue;
        }
        $mime = (string) ($item['mime_type'] ?? '');
        $ext = match (true) {
            str_contains($mime, 'jpeg') => 'jpg',
            str_contains($mime, 'png')  => 'png',
            str_contains($mime, 'webp') => 'webp',
            str_contains($mime, 'gif')  => 'gif',
            default                     => strtolower((string) pathinfo(parse_url($url, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION)) ?: 'bin',
        };
        $dest = $dir . '/media/' . (int) $item['id'] . '.' . $ext;
        if (is_file($dest) && filesize($dest) > 0) {
            $manifest['media']['saved']++;      /* already fetched by an earlier, interrupted run */
            continue;
        }
        if (download($url, $dest)) {
            $manifest['media']['saved']++;
        } else {
            $manifest['media']['failed'][] = ['id' => (int) $item['id'], 'url' => $url];
        }
        if (++$n % 40 === 0) {
            echo "    … {$n}\n";
        }
    }
    echo "    saved {$manifest['media']['saved']} of {$manifest['media']['requested']}, "
        . count($manifest['media']['failed']) . " failed\n";
}

$manifest['bytes_total'] = 0;
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    $manifest['bytes_total'] += $f->getSize();
}
file_put_contents($dir . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

/* zip it, so the backup is one file that can be moved off the machine */
$zipPath = $dir . '.zip';
$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile()) {
            $zip->addFile($f->getPathname(), basename($dir) . '/' . substr($f->getPathname(), strlen($dir) + 1));
        }
    }
    $zip->close();
}

printf("\n  folder: %s\n  zip:    %s (%.1f MB)\n", $dir, $zipPath, filesize($zipPath) / 1048576);
