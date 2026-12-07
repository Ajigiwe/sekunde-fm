<?php
declare(strict_types=1);

/**
 * Rendered-page cache. LiteSpeed does this in production; this keeps the same
 * behaviour locally and covers hosts where the LS cache plugin is not installed.
 * Stores full HTML keyed by path, with a short TTL and blunt invalidation.
 */

function cache_key(string $path): string
{
    return sha1($path);
}

function cache_get(string $path): ?string
{
    if (!config('site.cache_enabled', true)) {
        return null;
    }
    $stmt = db()->prepare('SELECT html FROM page_cache WHERE path_hash = :h AND expires_at > UTC_TIMESTAMP()');
    $stmt->execute([':h' => cache_key($path)]);
    $html = $stmt->fetchColumn();
    /* The CSP nonce is new on every request, so the stored copy carries a
       placeholder instead of a stale value the browser would reject. */
    return is_string($html) ? str_replace(CSP_NONCE_MARKER, csp_nonce(), $html) : null;
}

function cache_put(string $path, string $html): void
{
    $html = str_replace(csp_nonce(), CSP_NONCE_MARKER, $html);
    if (!config('site.cache_enabled', true)) {
        return;
    }
    $ttl = (int) config('site.cache_ttl', 120);
    $stmt = db()->prepare(
        'INSERT INTO page_cache (path_hash, html, expires_at) VALUES (:h, :html, UTC_TIMESTAMP() + INTERVAL :ttl SECOND)
         ON DUPLICATE KEY UPDATE html = VALUES(html), expires_at = VALUES(expires_at)'
    );
    $stmt->bindValue(':h', cache_key($path));
    $stmt->bindValue(':html', $html);
    $stmt->bindValue(':ttl', $ttl, PDO::PARAM_INT);
    $stmt->execute();
}

/** Called whenever content changes, so readers never see a stale front page. */
function cache_flush(): void
{
    try {
        db()->exec('DELETE FROM page_cache');
    } catch (Throwable $e) {
        error_log('cache flush failed: ' . $e->getMessage());
    }
}

/** Only anonymous, query-free GETs of public pages are cacheable. */
function cache_allowed(string $method, string $path): bool
{
    if ($method !== 'GET' || !empty($_GET) || !empty($_SESSION['uid'])) {
        return false;
    }
    if (str_starts_with($path, '/admin')) {
        return false;
    }
    return (bool) preg_match('#^/(listen/?)?$|^/category/[a-z0-9-]+(/page/\d+)?/?$|^/page/[a-z0-9-]+/?$|^/\d{4}/\d{2}/\d{2}/[a-z0-9-]+/?$#', $path);
}
