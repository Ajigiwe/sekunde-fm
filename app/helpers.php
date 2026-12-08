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
 * Like asset(), but for files at the document root (favicon.ico and friends).
 * The version string matters more here than anywhere else: browsers cache a
 * favicon — and a failed favicon request — far longer than other files.
 */
function root_asset(string $file): string
{
    $path = SEK_PUBLIC . '/' . ltrim($file, '/');
    $version = is_file($path) ? substr(md5((string) filemtime($path)), 0, 8) : '0';
    return url(ltrim($file, '/')) . '?v=' . $version;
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

/**
 * Per-request nonce for the inline <script> blocks, so a strict script-src can be
 * used without 'unsafe-inline'. Stable for the life of the request.
 */
/**
 * Keep a <title> inside the ~60 characters Google shows before it truncates.
 * The brand suffix is preserved so every result still says who published it.
 */
function seo_title(string $title, int $max = 62): string
{
    $title = trim((string) preg_replace('/\s+/', ' ', $title));
    if (mb_strlen($title) <= $max) {
        return $title;
    }
    $brand = ' — Sekunde FM';
    $suffix = '';
    if (str_ends_with($title, $brand)) {
        $suffix = $brand;
        $title = mb_substr($title, 0, -mb_strlen($brand));
    }
    $room = $max - mb_strlen($suffix) - 1;
    if ($room < 20) {
        return mb_substr($title, 0, $max - 1) . '…';
    }
    $cut = mb_substr($title, 0, $room);
    $space = mb_strrpos($cut, ' ');
    if ($space !== false && $space > $room * 0.55) {
        $cut = mb_substr($cut, 0, $space);
    }
    return rtrim($cut, ' ,.;:—‑') . '…' . $suffix;
}

/** BreadcrumbList JSON-LD, so results can show Home › Section › Story. */
function breadcrumb_schema(array $items): string
{
    $list = [];
    $position = 1;
    foreach ($items as $name => $href) {
        $list[] = [
            '@type'    => 'ListItem',
            'position' => $position++,
            'name'     => $name,
            'item'     => $href,
        ];
    }
    return (string) json_encode([
        '@context'        => 'https://schema.org',
        '@type'           => 'BreadcrumbList',
        'itemListElement' => $list,
    ], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
}

const CSP_NONCE_MARKER = '{{CSP_NONCE}}';

function csp_nonce(): string
{
    static $nonce = null;
    if ($nonce === null) {
        $nonce = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
    }
    return $nonce;
}

/**
 * Strip a story body down to tags a newsroom actually needs.
 *
 * Story bodies are echoed as HTML, so whatever an editor can type is effectively
 * script on every reader's page — and the editor role can publish. Allowlist:
 * text formatting, links, lists, quotes, figures and simple tables. Anything that
 * can execute or load code (<script>, <iframe>, <object>, <style>, event
 * handlers, javascript: URLs, CSS expressions) never survives.
 */
function sanitize_story_html(string $html): string
{
    if (trim($html) === '') {
        return '';
    }
    if (!class_exists('DOMDocument')) {
        return strip_tags($html, '<p><br><strong><b><em><i><u><a><ul><ol><li><blockquote><h2><h3><h4><figure><figcaption><img><hr><table><thead><tbody><tr><th><td><span><div>');
    }

    /* tag => attributes worth keeping */
    static $allowed = [
        'p' => [], 'br' => [], 'hr' => [],
        'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 'small' => [],
        'a' => ['href', 'title', 'rel', 'target'],
        'ul' => [], 'ol' => [], 'li' => [],
        'blockquote' => ['cite'],
        'h2' => [], 'h3' => [], 'h4' => [],
        'figure' => [], 'figcaption' => [],
        'img' => ['src', 'alt', 'width', 'height', 'srcset', 'sizes', 'loading', 'decoding'],
        'table' => [], 'thead' => [], 'tbody' => [], 'tr' => [], 'th' => ['colspan', 'rowspan'], 'td' => ['colspan', 'rowspan'],
        'span' => [], 'div' => [], 'sup' => [], 'sub' => [],
    ];
    /* removed together with everything inside them */
    static $drop = ['script', 'style', 'iframe', 'object', 'embed', 'applet', 'form', 'input',
                    'button', 'select', 'textarea', 'link', 'meta', 'base', 'svg', 'math', 'template', 'noscript'];

    $previous = libxml_use_internal_errors(true);
    $doc = new DOMDocument('1.0', 'UTF-8');
    $doc->loadHTML('<?xml encoding="utf-8"?><div id="sek-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    $root = $doc->getElementById('sek-root');
    if ($root === null) {
        return '';
    }

    $walk = static function (DOMNode $node) use (&$walk, $allowed, $drop): void {
        for ($i = $node->childNodes->length - 1; $i >= 0; $i--) {
            $child = $node->childNodes->item($i);
            if ($child === null) {
                continue;
            }
            if ($child->nodeType === XML_TEXT_NODE || $child->nodeType === XML_CDATA_SECTION_NODE) {
                continue;
            }
            if ($child->nodeType !== XML_ELEMENT_NODE) {
                $node->removeChild($child);
                continue;
            }

            $tag = strtolower($child->nodeName);
            if (in_array($tag, $drop, true)) {
                $node->removeChild($child);
                continue;
            }
            if (!array_key_exists($tag, $allowed)) {
                /* unknown but harmless wrapper: keep the text, drop the tag */
                while ($child->firstChild !== null) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }

            $keep = $allowed[$tag];
            for ($a = $child->attributes->length - 1; $a >= 0; $a--) {
                $attr = $child->attributes->item($a);
                if ($attr === null) {
                    continue;
                }
                $name = strtolower($attr->nodeName);
                if (!in_array($name, $keep, true)) {
                    $child->removeAttribute($attr->nodeName);
                    continue;
                }
                if ($name === 'href' || $name === 'src' || $name === 'srcset' || $name === 'cite') {
                    $value = trim($attr->nodeValue ?? '');
                    $scheme = strtolower((string) preg_replace('/[^a-z0-9+.:\/-].*/i', '', $value));
                    $ok = preg_match('#^(https?:|mailto:|tel:|/|\#|\.\.?/)#i', $scheme) === 1
                        || ($name !== 'href' && preg_match('#^data:image/#i', $value) === 1);
                    if (!$ok) {
                        $child->removeAttribute($attr->nodeName);
                    }
                }
            }
            if ($tag === 'a' && $child->getAttribute('target') === '_blank') {
                $child->setAttribute('rel', 'noopener noreferrer');
            }

            $walk($child);
        }
    };
    $walk($root);

    $out = '';
    foreach ($root->childNodes as $child) {
        $out .= $doc->saveHTML($child);
    }
    return $out;
}
