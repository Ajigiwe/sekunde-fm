<?php
declare(strict_types=1);

/**
 * WordPress produced percent-encoded slugs for headlines containing the cedi
 * sign (e.g. gh%c2%a22bn-in-arrears…). They work, but they are ugly and fragile.
 * This renames them to plain ASCII and records a 301 from the old URL so no
 * inbound link or search result breaks.
 *
 * Usage: php tools/fix_slugs.php [--dry-run]
 */

require __DIR__ . '/../app/db.php';

$dry = in_array('--dry-run', $argv, true);
$pdo = db();

$rows = $pdo->query("SELECT id, slug, title, published_at FROM posts WHERE slug LIKE '%\%%'")->fetchAll();
printf("percent-encoded slugs: %d%s\n", count($rows), $dry ? ' (dry run)' : '');

$update = $pdo->prepare('UPDATE posts SET slug = :slug WHERE id = :id');
$redir  = $pdo->prepare('INSERT INTO redirects (from_path, to_path, code) VALUES (:f, :t, 301)
                         ON DUPLICATE KEY UPDATE to_path = VALUES(to_path)');
$exists = $pdo->prepare('SELECT COUNT(*) FROM posts WHERE slug = :s AND id <> :id');

$changed = 0;
foreach ($rows as $row) {
    $decoded = rawurldecode($row['slug']);
    $clean = strtolower($decoded);
    $clean = preg_replace('/[^a-z0-9]+/', '-', $clean) ?? '';
    $clean = trim($clean, '-');

    if ($clean === '' || $clean === $row['slug']) {
        continue;
    }
    $exists->execute([':s' => $clean, ':id' => $row['id']]);
    if ((int) $exists->fetchColumn() > 0) {
        $clean .= '-' . $row['id'];
    }

    $ts = strtotime($row['published_at'] . ' UTC');
    $old = sprintf('/%s/%s/%s/%s/', date('Y', $ts), date('m', $ts), date('d', $ts), $row['slug']);
    $new = sprintf('/%s/%s/%s/%s/', date('Y', $ts), date('m', $ts), date('d', $ts), $clean);

    printf("  %s\n  -> %s\n", $old, $new);
    if (!$dry) {
        $update->execute([':slug' => $clean, ':id' => $row['id']]);
        $redir->execute([':f' => $old, ':t' => $new]);
        $changed++;
    }
}

if (!headers_sent() && !$dry) {
    echo "\nredirects written: $changed\n";
}
