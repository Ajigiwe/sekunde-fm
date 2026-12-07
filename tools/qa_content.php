<?php
declare(strict_types=1);

/**
 * Content QA sweep over the migrated WordPress stories.
 * Read-only unless --fix is passed (and even then it only touches safe things).
 *
 * Usage: php tools/qa_content.php [--fix]
 */

require __DIR__ . '/../app/db.php';

$fix = in_array('--fix', $argv, true);
$pdo = db();
$issues = [
    'missing image on disk'   => [],
    'inline image missing'    => [],
    'empty dek'               => [],
    'short body (<300 chars)' => [],
    'title ends with space'   => [],
    'double space in title'   => [],
    'slug oddity'             => [],
    'missing category'        => [],
    'future publish date'     => [],
    'body has wp- comments'   => [],
    'title too long (>120)'   => [],
    'non-ascii in slug'       => [],
];

$posts = $pdo->query('SELECT id, slug, title, dek, body, image, published_at, category_id FROM posts')->fetchAll();

foreach ($posts as $p) {
    $label = substr($p['title'], 0, 60);

    if (!empty($p['image'])) {
        $abs = __DIR__ . '/../public/' . ltrim($p['image'], '/');
        if (!is_file($abs)) {
            $issues['missing image on disk'][] = "$label [{$p['image']}]";
        }
    }

    if (preg_match_all('#<img[^>]+src="([^"]+)"#i', $p['body'], $m)) {
        foreach ($m[1] as $src) {
            if (str_contains($src, '/uploads/')) {
                $rel = 'uploads/' . explode('/uploads/', $src, 2)[1];
                if (!is_file(__DIR__ . '/../public/' . $rel)) {
                    $issues['inline image missing'][] = "$label [{$src}]";
                }
            }
        }
    }

    if (trim((string) $p['dek']) === '') {
        $issues['empty dek'][] = $label;
    }
    if (mb_strlen(strip_tags($p['body'])) < 300) {
        $issues['short body (<300 chars)'][] = $label . ' (' . mb_strlen(strip_tags($p['body'])) . ' chars)';
    }
    if ($p['title'] !== rtrim($p['title'])) {
        $issues['title ends with space'][] = $label;
    }
    if (str_contains($p['title'], '  ')) {
        $issues['double space in title'][] = $label;
    }
    if (preg_match('/--$|^-|-$/', $p['slug']) || preg_match('/[^a-z0-9-]/', $p['slug'])) {
        $issues['slug oddity'][] = $p['slug'];
    }
    if (empty($p['category_id'])) {
        $issues['missing category'][] = $label;
    }
    if ($p['published_at'] > gmdate('Y-m-d H:i:s')) {
        $issues['future publish date'][] = $label . ' (' . $p['published_at'] . ')';
    }
    if (str_contains($p['body'], '<!--')) {
        $issues['body has wp- comments'][] = $label;
    }
    if (mb_strlen($p['title']) > 120) {
        $issues['title too long (>120)'][] = mb_strlen($p['title']) . ' chars: ' . $label;
    }
    if (preg_match('/[^a-z0-9-]/', $p['slug'])) {
        $issues['non-ascii in slug'][] = $p['slug'];
    }
}

printf("QA sweep: %d stories\n\n", count($posts));
$total = 0;
foreach ($issues as $name => $rows) {
    $total += count($rows);
    printf("%-26s %4d\n", $name, count($rows));
    foreach (array_slice($rows, 0, 3) as $r) {
        echo "    - $r\n";
    }
    if (count($rows) > 3) {
        echo '    … ' . (count($rows) - 3) . " more\n";
    }
}
printf("\nfindings: %d\n", $total);

if ($fix) {
    $fixed = 0;
    $stmt = $pdo->prepare('UPDATE posts SET title = :t WHERE id = :id');
    foreach ($posts as $p) {
        $clean = preg_replace('/\s+/', ' ', trim($p['title']));
        if ($clean !== $p['title']) {
            $stmt->execute([':t' => $clean, ':id' => $p['id']]);
            $fixed++;
        }
    }
    $pdo->exec("UPDATE posts SET dek = LEFT(TRIM(REGEXP_REPLACE(body, '<[^>]+>', ' ')), 200)
                WHERE (dek IS NULL OR dek = '') AND body LIKE '<p>%'");
    printf("\nfixed: %d titles normalised, empty deks filled from body\n", $fixed);
}
