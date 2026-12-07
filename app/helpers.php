<?php
declare(strict_types=1);

/** Small view helpers. Keep markup escaping boring and consistent. */

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = '/'): string
{
    $base = rtrim(config('site.base_url'), '/');
    return $base . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    return url('assets/' . ltrim($path, '/')) . '?v=' . substr(md5((string) @filemtime(SEK_PUBLIC . '/assets/' . ltrim($path, '/'))), 0, 8);
}

/**
 * The real logo, if the file has been dropped into assets/img. Returns null when it
 * has not, so templates fall back to plain type instead of showing a broken image.
 */
function brand_asset(string $file): ?string
{
    return is_file(SEK_PUBLIC . '/assets/img/' . $file) ? asset('img/' . $file) : null;
}

/** Public path for an uploaded image, with a sensible fallback. */
function media_url(?string $path): string
{
    if (!$path) {
        return asset('img/placeholder.svg');
    }
    if (str_starts_with($path, 'http')) {
        return $path;
    }
    /* A path that does not exist on disk must never render as a broken image. */
    if (!media_exists($path)) {
        $repaired = media_repair($path);
        if ($repaired === null) {
            return asset('img/placeholder.svg');
        }
        $path = $repaired;
    }
    return url($path);
}

/** Does this local media path point at a real file? */
function media_exists(string $path): bool
{
    $clean = ltrim(str_replace((string) config('site.base_url'), '', $path), '/');
    return is_file(SEK_PUBLIC . '/' . $clean);
}

/**
 * Someone typed a bare filename ("EmbeddedCover.jpg") or the wrong folder.
 * Look for a unique file with that name inside uploads and use it instead.
 */
function media_repair(string $path): ?string
{
    $base = basename(str_replace('\\', '/', $path));
    if ($base === '' || $base === '.' || $base === '..') {
        return null;
    }
    $stem = preg_replace('/-(400|800|1600)$/', '', pathinfo($base, PATHINFO_FILENAME));

    static $index = null;
    if ($index === null) {
        $index = [];
        $dir = SEK_PUBLIC . '/uploads';
        if (is_dir($dir)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->isFile() && str_ends_with($file->getFilename(), '.webp')) {
                    $index[$file->getFilename()] = 'uploads/' . str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
                }
            }
        }
    }

    foreach (["{$stem}-800.webp", "{$stem}.webp", "{$stem}-400.webp"] as $candidate) {
        if (isset($index[$candidate])) {
            return $index[$candidate];
        }
    }
    return null;
}

function human_date(?string $utcSql, bool $withTime = true): string
{
    if (!$utcSql) {
        return '';
    }
    $dt = new DateTimeImmutable($utcSql, new DateTimeZone('UTC'));
    $dt = $dt->setTimezone(new DateTimeZone('Africa/Accra'));
    return $withTime ? $dt->format('j M Y, g:ia') : $dt->format('j F Y');
}

function time_ago(?string $utcSql): string
{
    if (!$utcSql) {
        return '';
    }
    $then = new DateTimeImmutable($utcSql, new DateTimeZone('UTC'));
    $diff = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->getTimestamp() - $then->getTimestamp();
    if ($diff < 3600) {
        return max(1, (int) round($diff / 60)) . ' min ago';
    }
    if ($diff < 86400) {
        return (int) round($diff / 3600) . ' hr ago';
    }
    if ($diff < 604800) {
        return (int) round($diff / 86400) . ' days ago';
    }
    return human_date($utcSql, false);
}

function excerpt_of(?string $html, int $chars = 160): string
{
    $text = trim(preg_replace('/\s+/', ' ', strip_tags((string) $html)));
    return mb_strlen($text) > $chars ? mb_substr($text, 0, $chars - 1) . '…' : $text;
}

function reading_time(string $html): int
{
    $words = str_word_count(strip_tags($html));
    return max(1, (int) ceil($words / 220));
}

/** Render a view inside the front layout. */
function render(string $view, array $data = [], string $layout = 'front'): void
{
    $data['settings'] ??= App\Models\Setting::all();
    extract($data, EXTR_SKIP);

    ob_start();
    require SEK_APP . '/views/' . $view . '.php';
    $content = responsive_images(ob_get_clean());

    require SEK_APP . '/views/layouts/' . $layout . '.php';
}

/**
 * Upgrade flat <img src="…-800.webp"> tags to responsive ones: srcset with the
 * 400/800/1600 variants we already generated, plus sizes and intrinsic sizing.
 * Runs on the rendered HTML, so every template benefits without being touched.
 */
function responsive_images(string $html): string
{
    return (string) preg_replace_callback(
        '#<img\b([^>]*?)src="([^"]*?/uploads/[^"]*?)(-800)?\.webp"([^>]*)>#i',
        static function (array $m): string {
            $before = $m[1];
            $src    = $m[2] . ($m[3] ?? '') . '.webp';
            $after  = $m[4];

            /* our naming: <stem>.webp is 1600w, <stem>-800.webp and <stem>-400.webp */
            $stem = preg_replace('/-800$/', '', $m[2] . ($m[3] ?? ''));
            $dir  = SEK_PUBLIC . '/' . ltrim(str_replace((string) config('site.base_url'), '', $stem), '/');

            $srcset = [];
            foreach ([400 => '-400', 800 => '-800', 1600 => ''] as $w => $suffix) {
                if (is_file($dir . $suffix . '.webp')) {
                    $srcset[] = $stem . $suffix . '.webp ' . $w . 'w';
                }
            }
            if (count($srcset) < 2) {
                return $m[0];
            }

            $attrs = $before . 'src="' . $src . '"';
            if (!preg_match('/\bsrcset=/i', $before . $after)) {
                $attrs .= ' srcset="' . implode(', ', $srcset) . '"';
            }
            if (!preg_match('/\bsizes=/i', $before . $after)) {
                $attrs .= ' sizes="(max-width: 560px) 100vw, (max-width: 1024px) 50vw, 380px"';
            }
            if (!preg_match('/\b(loading|fetchpriority)=/i', $before . $after)) {
                $attrs .= ' loading="lazy"';
            }
            $attrs .= ' decoding="async"';

            return '<img' . $attrs . $after . '>';
        },
        $html
    );
}

function view_partial(string $name, array $data = []): void
{
    extract($data, EXTR_SKIP);
    require SEK_APP . '/views/partials/' . $name . '.php';
}

/**
 * If this path exists in the redirects table, send the reader there.
 * Used by controllers before they give up and show a 404.
 */
function redirect_if_mapped(string $path): void
{
    try {
        $stmt = db()->prepare('SELECT to_path, code FROM redirects WHERE from_path = :p LIMIT 1');
        $stmt->execute([':p' => $path]);
        $row = $stmt->fetch();
    } catch (Throwable $e) {
        return;
    }
    if (!$row) {
        return;
    }
    $target = str_starts_with($row['to_path'], 'http') ? $row['to_path'] : url($row['to_path']);
    header('Location: ' . $target, true, (int) $row['code']);
    exit;
}

function abort(int $code, string $message = ''): never
{
    http_response_code($code);
    render('errors/' . ($code === 404 ? '404' : 'generic'), ['message' => $message, 'code' => $code]);
    exit;
}
