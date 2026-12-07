<?php
declare(strict_types=1);

/**
 * Day 0 migration: WordPress -> MySQL, read-only against the public REST API.
 *
 * Usage: php tools/import_wordpress.php
 * Re-runnable: rows are matched on legacy_wp_id, so a second run updates
 * instead of duplicating.
 */

require __DIR__ . '/../app/db.php';

const SOURCE = 'https://sekundefm.com';
const PAGE_SIZE = 50;

function api(string $path): array
{
    $url = SOURCE . '/wp-json/wp/v2/' . $path;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 60,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT      => 'SekundeFM-Migration/1.0',
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code === 400 && is_string($body) && str_contains($body, 'rest_post_invalid_page_number')) {
        return [];   // past the last page - normal end of the archive
    }
    if ($body === false || $code !== 200) {
        throw new RuntimeException("GET $url failed (HTTP $code)");
    }
    $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    return is_array($data) ? $data : [];
}

function clean_html(string $html): string
{
    $html = preg_replace('/<!--.*?-->/s', '', $html);           // gut
    $html = preg_replace('/\s(class|id)="[^"]*"/i', '', $html);  // wp block classes
    $html = preg_replace('#<a\b[^>]*href="' . preg_quote(SOURCE, '#') . '([^"]*)"#i', '<a href="$1"', $html);
    $html = preg_replace('#https?://(www\.)?sekundefm\.com/wp-content/uploads/#i', '/uploads/', $html);
    return trim($html);
}

function slugify(string $text): string
{
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim($text, '-') ?: 'author';
}

$pdo = db();
$pdo->beginTransaction();

/* ---------- categories ---------- */
$catMap = [];   // wp id => local id
foreach (api('categories?per_page=100') as $c) {
    $stmt = $pdo->prepare(
        'INSERT INTO categories (name, slug, description, legacy_wp_id)
         VALUES (:name, :slug, :desc, :wp)
         ON DUPLICATE KEY UPDATE name = VALUES(name), legacy_wp_id = VALUES(legacy_wp_id)'
    );
    $stmt->execute([
        ':name' => html_entity_decode($c['name'], ENT_QUOTES, 'UTF-8'),
        ':slug' => $c['slug'],
        ':desc' => trim(strip_tags($c['description'] ?? '')) ?: null,
        ':wp'   => $c['id'],
    ]);
    $id = $pdo->query('SELECT id FROM categories WHERE slug = ' . $pdo->quote($c['slug']))->fetchColumn();
    $catMap[$c['id']] = (int) $id;
    printf("category  %-14s wp:%-4d local:%d\n", $c['slug'], $c['id'], $id);
}

/* ---------- users ---------- */
$userMap = [];
foreach (api('users?per_page=100') as $u) {
    $name = html_entity_decode($u['name'], ENT_QUOTES, 'UTF-8');
    $slug = slugify($u['slug'] ?? $name);
    $stmt = $pdo->prepare(
        'INSERT INTO users (name, slug, email, password_hash, role, bio)
         VALUES (:name, :slug, :email, :hash, "admin", :bio)
         ON DUPLICATE KEY UPDATE name = VALUES(name)'
    );
    $stmt->execute([
        ':name'  => $name,
        ':slug'  => $slug,
        ':email' => $slug . '@sekundefm.com',
        ':hash'  => password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), // unusable until reset
        ':bio'   => trim(strip_tags($u['description'] ?? '')) ?: null,
    ]);
    $id = $pdo->query('SELECT id FROM users WHERE slug = ' . $pdo->quote($slug))->fetchColumn();
    $userMap[$u['id']] = (int) $id;
    printf("user      %-14s local:%d\n", $slug, $id);
}

/* ---------- posts ---------- */
$inserted = 0;
$updated  = 0;
$imageUrls = [];

for ($page = 1; ; $page++) {
    $batch = api('posts?per_page=' . PAGE_SIZE . '&page=' . $page . '&_embed=wp:featuredmedia&orderby=date&order=asc');
    if (!$batch) {
        break;
    }
    foreach ($batch as $p) {
        $catId   = $catMap[$p['categories'][0] ?? 0] ?? null;
        $author  = $userMap[$p['author'] ?? 0] ?? null;
        $image   = null;
        $featured = $p['_embedded']['wp:featuredmedia'][0]['source_url'] ?? null;
        if ($featured) {
            $imageUrls[] = $featured;
            $image = 'remote:' . $featured;   // downloaded on Day 1 by tools/images_to_webp.php
        }

        $row = [
            ':slug'   => $p['slug'],
            ':title'  => html_entity_decode(strip_tags($p['title']['rendered']), ENT_QUOTES, 'UTF-8'),
            ':dek'    => trim(html_entity_decode(strip_tags($p['excerpt']['rendered'] ?? ''), ENT_QUOTES, 'UTF-8')) ?: null,
            ':body'   => clean_html($p['content']['rendered'] ?? ''),
            ':cat'    => $catId,
            ':author' => $author,
            ':image'  => $image,
            ':status' => $p['status'] === 'publish' ? 'published' : 'draft',
            ':pub'    => $p['date_gmt'] ?? null,
            ':wp'     => $p['id'],
        ];

        $existing = $pdo->prepare('SELECT id FROM posts WHERE legacy_wp_id = :wp');
        $existing->execute([':wp' => $p['id']]);
        if ($existing->fetchColumn()) {
            $pdo->prepare(
                'UPDATE posts SET slug=:slug, title=:title, dek=:dek, body=:body, category_id=:cat,
                 author_id=:author, image=:image, status=:status, published_at=:pub WHERE legacy_wp_id=:wp'
            )->execute($row);
            $updated++;
        } else {
            $pdo->prepare(
                'INSERT INTO posts (slug, title, dek, body, category_id, author_id, image, status, published_at, legacy_wp_id)
                 VALUES (:slug, :title, :dek, :body, :cat, :author, :image, :status, :pub, :wp)'
            )->execute($row);
            $inserted++;
        }
    }
    printf("page %-2d  fetched %d posts (new %d, updated %d)\n", $page, count($batch), $inserted, $updated);
}

$pdo->commit();

$total = (int) $pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn();
printf("\nDONE  posts in database: %d  (inserted %d, updated %d)\n", $total, $inserted, $updated);
$gap = $pdo->query('SELECT MIN(published_at) a, MAX(published_at) b FROM posts')->fetch();
printf("range  %s  ->  %s\n", $gap['a'], $gap['b']);
file_put_contents(__DIR__ . '/../storage/import/featured-images.txt', implode("\n", array_unique($imageUrls)));
printf("featured image URLs listed: %d\n", count(array_unique($imageUrls)));
