<?php
declare(strict_types=1);

/**
 * Register the images migrated from WordPress in the media library so the
 * editor's picker can use them. Safe to re-run: paths already present are skipped.
 *
 * Usage: php tools/import_media.php
 */

require __DIR__ . '/../app/db.php';

$root = __DIR__ . '/../public';
$existing = array_column(db()->query('SELECT path FROM media')->fetchAll(), 'path');
$seen = array_flip($existing);

$stmt = db()->prepare(
    'INSERT INTO media (path, width, height, alt, mime, bytes) VALUES (:p, :w, :h, :alt, :m, :b)'
);

$added = 0;
$skipped = 0;

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root . '/uploads', FilesystemIterator::SKIP_DOTS)
);

foreach ($iterator as $file) {
    if (!$file->isFile() || !str_ends_with($file->getFilename(), '-800.webp')) {
        continue;
    }
    $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    if (isset($seen[$path])) {
        $skipped++;
        continue;
    }

    $size = @getimagesize($file->getPathname());
    $stmt->execute([
        ':p'   => $path,
        ':w'   => $size[0] ?? null,
        ':h'   => $size[1] ?? null,
        ':alt' => null,
        ':m'   => 'image/webp',
        ':b'   => $file->getSize(),
    ]);
    $seen[$path] = true;
    $added++;
}

printf("media library: %d added, %d already registered, %d total now\n",
    $added, $skipped, (int) db()->query('SELECT COUNT(*) FROM media')->fetchColumn());
