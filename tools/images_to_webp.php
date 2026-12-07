<?php
declare(strict_types=1);

/**
 * Day 1 media pipeline: pull every image the old site referenced, convert to
 * WebP at three widths, and rewrite posts.image / post body URLs to local paths.
 *
 * Usage: php tools/images_to_webp.php [--limit=N] [--dry-run]
 * Safe to re-run: existing files are skipped.
 */

require __DIR__ . '/../app/db.php';

const SOURCE       = 'https://sekundefm.com';
const WIDTHS       = [1600, 800, 400];
const QUALITY      = 82;
const UPLOADS_DIR  = __DIR__ . '/../public/uploads';

$dryRun = in_array('--dry-run', $argv, true);
$limit  = null;
foreach ($argv as $arg) {
    if (preg_match('/^--limit=(\d+)$/', $arg, $m)) {
        $limit = (int) $m[1];
    }
}

$pdo = db();
$pdo->beginTransaction();

/* ---------- 1. collect every image the content needs ---------- */
$images = [];

foreach ($pdo->query("SELECT id, image FROM posts WHERE image LIKE 'remote:%'")->fetchAll() as $row) {
    $images[substr($row['image'], 7)] = true;
}
foreach ($pdo->query('SELECT id, body FROM posts')->fetchAll() as $row) {
    if (preg_match_all('#(?:/uploads/|wp-content/uploads/)([^"\')\s]+\.(?:jpe?g|png|gif|webp))#i', $row['body'], $m)) {
        foreach ($m[1] as $rel) {
            $images['/wp-content/uploads/' . ltrim($rel, '/')] = true;
        }
    }
}
$images = array_keys($images);
printf("images referenced: %d%s\n", count($images), $limit ? " (limited to $limit)" : '');
if ($limit) {
    $images = array_slice($images, 0, $limit);
}

/* ---------- helpers ---------- */
function remote_url(string $path): string
{
    if (str_starts_with($path, 'http')) {
        return $path;
    }
    $path = preg_replace('#^/?(uploads|wp-content/uploads)/#', '/wp-content/uploads/', '/' . ltrim($path, '/'));
    return SOURCE . $path;
}

/** /wp-content/uploads/2026/10/Name.JPG -> uploads/2026/10/name */
function local_stem(string $path): string
{
    $path = preg_replace('#^.*?uploads/#', '', $path);
    $path = preg_replace('/\.[a-z0-9]+$/i', '', $path);
    $parts = explode('/', $path);
    $name = array_pop($parts);
    $name = strtolower(preg_replace('/[^a-zA-Z0-9._-]+/', '-', $name));
    $name = trim($name, '-');
    $dir = implode('/', array_map(static fn ($p) => preg_replace('/[^a-z0-9-]/', '', strtolower($p)), $parts));
    if ($dir === '' || !preg_match('#^\d{4}/\d{2}$#', $dir)) {
        $dir = date('Y/m');
    }
    return $dir . '/' . ($name !== '' ? $name : 'image');
}

function download(string $url): ?string
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 45,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT      => 'SekundeFM-Migration/1.0',
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($code === 200 && is_string($body) && strlen($body) > 500) ? $body : null;
}

function save_webp(string $binary, string $dest, int $maxWidth): bool
{
    $src = @imagecreatefromstring($binary);
    if (!$src) {
        return false;
    }
    // GD refuses to write WebP from palette images (GIF/PNG-8) - promote first.
    if (!imageistruecolor($src)) {
        imagepalettetotruecolor($src);
    }
    $w = imagesx($src);
    $h = imagesy($src);
    if ($w > $maxWidth) {
        $nh = (int) round($h * ($maxWidth / $w));
        $dst = imagecreatetruecolor($maxWidth, $nh);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $maxWidth, $nh, $w, $h);
        imagedestroy($src);
        $src = $dst;
    }
    $ok = imagewebp($src, $dest, QUALITY);
    imagedestroy($src);
    return $ok;
}

/* ---------- 2. download + convert ---------- */
$done = 0;
$failed = [];
$bytesIn = 0;
$bytesOut = 0;

foreach ($images as $path) {
    $url  = remote_url($path);
    $stem = local_stem($path);
    $master = UPLOADS_DIR . '/' . $stem . '.webp';

    if (is_file($master)) {
        continue;
    }
    if ($dryRun) {
        printf("would fetch %s -> %s.webp\n", basename($url), $stem);
        continue;
    }

    $binary = download($url);
    if ($binary === null) {
        $failed[] = $url;
        continue;
    }
    $dir = dirname($master);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        $failed[] = $url . ' (mkdir)';
        continue;
    }

    $bytesIn += strlen($binary);
    $ok = true;
    foreach (WIDTHS as $w) {
        $target = $w === max(WIDTHS) ? $master : UPLOADS_DIR . '/' . $stem . '-' . $w . '.webp';
        if (!save_webp($binary, $target, $w)) {
            $ok = false;
        } else {
            $bytesOut += (int) filesize($target);
        }
    }
    if ($ok) {
        $done++;
    } else {
        $failed[] = $url . ' (decode)';
    }
}

/* ---------- 3. rewrite the database ---------- */
if (!$dryRun) {
    $setFeatured = $pdo->prepare('UPDATE posts SET image = :img WHERE image = :old');
    foreach ($pdo->query("SELECT id, image FROM posts WHERE image LIKE 'remote:%'")->fetchAll() as $row) {
        $stem = local_stem(substr($row['image'], 7));
        $setFeatured->execute([
            ':img' => 'uploads/' . $stem . '-800.webp',
            ':old' => $row['image'],
        ]);
    }

    /* body images: /uploads/2026/10/x.jpg -> uploads/2026/10/x.webp, protocol-relative */
    $rewrite = static function (string $html): string {
        return (string) preg_replace_callback(
            '#(?:https?://(?:www\.)?sekundefm\.com)?(?:/wp-content/uploads|/uploads)/([^"\')\s]+?)\.(?:jpe?g|png|gif|webp)#i',
            static function (array $m): string {
                $stem = local_stem('/wp-content/uploads/' . $m[1] . '.jpg');
                $base = rtrim(parse_url(config_base(), PHP_URL_PATH) ?? '/', '/');
                return $base . '/uploads/' . $stem . '-800.webp';
            },
            $html
        );
    };

    $updateBody = $pdo->prepare('UPDATE posts SET body = :b WHERE id = :id');
    foreach ($pdo->query('SELECT id, body FROM posts')->fetchAll() as $row) {
        $new = $rewrite($row['body']);
        if ($new !== $row['body']) {
            $updateBody->execute([':b' => $new, ':id' => $row['id']]);
        }
    }
    $pdo->commit();
}

function config_base(): string
{
    $cfg = require __DIR__ . '/../app/config.php';
    return $cfg['site']['base_url'];
}

printf("\nconverted: %d  failed: %d  downloaded %.1f MB -> %.1f MB webp (all widths)\n",
    $done, count($failed), $bytesIn / 1e6, $bytesOut / 1e6);
foreach (array_slice($failed, 0, 8) as $f) {
    echo "  FAILED $f\n";
}
