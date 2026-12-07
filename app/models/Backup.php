<?php
declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;
use ZipArchive;

/**
 * Backup / restore for the whole site.
 *
 * A backup is one zip in storage/backups (outside the web root) holding:
 *   meta.json    - what this is, when, from which database, row counts
 *   data.json    - every table as {columns, rows} (used for restore)
 *   restore.sql  - the same data as portable SQL (for phpMyAdmin / mysqldump)
 *   uploads/...  - optional: every image, so a restore is complete
 *
 * Restore reads data.json, so it never has to parse SQL: values go back
 * through prepared statements and nothing can be lost to quoting or charset.
 */
final class Backup
{
    /** Volatile tables that must never be restored (they rebuild themselves). */
    private const SKIP = ['page_cache'];

    private const KEEP = 12;

    public static function dir(): string
    {
        $dir = SEK_ROOT . '/storage/backups';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        return $dir;
    }

    /** @return array{ok:bool,file?:string,size?:int,error?:string} */
    public static function create(bool $withImages = false): array
    {
        if (!class_exists(ZipArchive::class)) {
            return ['ok' => false, 'error' => 'The PHP zip extension is not installed.'];
        }
        @set_time_limit(600);

        $pdo  = db();
        $dump = [];
        $counts = [];

        foreach (self::tables($pdo) as $table) {
            $columns = array_column(
                $pdo->query('SHOW COLUMNS FROM `' . $table . '`')->fetchAll(PDO::FETCH_ASSOC),
                'Field'
            );
            $rows = $pdo->query('SELECT * FROM `' . $table . '`')->fetchAll(PDO::FETCH_NUM);
            $dump[$table] = ['columns' => $columns, 'rows' => $rows];
            $counts[$table] = count($rows);
        }

        $stamp = gmdate('Y-m-d-His');
        $name  = 'backup-' . $stamp . ($withImages ? '-full' : '') . '.zip';
        $path  = self::dir() . '/' . $name;

        $meta = [
            'format'     => 'sekunde-backup/1',
            'created'    => gmdate('c'),
            'site'       => (string) (Setting::get('site_name') ?: 'Sekunde FM'),
            'base_url'   => (string) config('site.base_url'),
            'php'        => PHP_VERSION,
            'database'   => (string) $pdo->query('SELECT DATABASE()')->fetchColumn(),
            'server'     => (string) $pdo->query('SELECT VERSION()')->fetchColumn(),
            'with_images'=> $withImages,
            'counts'     => $counts,
        ];

        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return ['ok' => false, 'error' => 'Could not create the zip file in storage/backups.'];
        }
        $zip->addFromString('meta.json', (string) json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $zip->addFromString('data.json', (string) json_encode(
            ['format' => 'sekunde-backup/1', 'tables' => $dump],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ));
        $zip->addFromString('restore.sql', self::toSql($dump, $counts));

        if ($withImages) {
            $root = SEK_PUBLIC . '/uploads';
            if (is_dir($root)) {
                $it = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
                );
                foreach ($it as $file) {
                    if (!$file->isFile()) {
                        continue;
                    }
                    $zip->addFile($file->getPathname(), 'uploads/' . str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1)));
                }
            }
        }

        if (!$zip->close()) {
            return ['ok' => false, 'error' => 'The zip file could not be finished. Check disk space and permissions on storage/backups.'];
        }

        self::prune();

        return ['ok' => true, 'file' => $name, 'size' => (int) @filesize($path)];
    }

    /** @return array<int, array{file:string,size:int,created:int,images:bool}> newest first */
    public static function all(): array
    {
        $out = [];
        foreach (glob(self::dir() . '/backup-*.zip') ?: [] as $path) {
            $name = basename($path);
            $out[] = [
                'file'    => $name,
                'size'    => (int) @filesize($path),
                'created' => (int) @filemtime($path),
                'images'  => str_ends_with($name, '-full.zip'),
            ];
        }
        usort($out, static fn (array $a, array $b): int => $b['created'] <=> $a['created']);
        return $out;
    }

    /** Resolve a backup name to a real path, refusing anything that could escape the folder. */
    public static function path(string $file): ?string
    {
        if (!preg_match('/^backup-\d{4}-\d{2}-\d{2}-\d{6}(-full)?\.zip$/', $file)) {
            return null;
        }
        $path = self::dir() . '/' . $file;
        return is_file($path) ? $path : null;
    }

    public static function delete(string $file): bool
    {
        $path = self::path($file);
        return $path !== null && @unlink($path);
    }

    /**
     * Restore from a backup zip. Always takes a safety snapshot of the current
     * database first, so a mistaken restore is itself reversible.
     *
     * @return array{ok:bool,restored?:array<string,int>,snapshot?:string,error?:string}
     */
    public static function restore(string $zipPath): array
    {
        if (!is_file($zipPath)) {
            return ['ok' => false, 'error' => 'That backup file no longer exists.'];
        }
        @set_time_limit(900);

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return ['ok' => false, 'error' => 'That file is not a readable zip archive.'];
        }
        $raw = $zip->getFromName('data.json');
        if ($raw === false) {
            $zip->close();
            return ['ok' => false, 'error' => 'This zip has no data.json - it is not a Sekunde FM backup.'];
        }
        $data = json_decode($raw, true);
        $zip->close();

        if (!is_array($data) || ($data['format'] ?? '') !== 'sekunde-backup/1' || empty($data['tables'])) {
            return ['ok' => false, 'error' => 'This backup is not in the expected format.'];
        }
        if (count($data['tables']) > 40) {
            return ['ok' => false, 'error' => 'This backup contains an unexpected number of tables.'];
        }

        /* 1. safety snapshot of what is live right now */
        $snap = self::create(false);
        if (!$snap['ok']) {
            return ['ok' => false, 'error' => 'Could not take a safety snapshot, so the restore was not started: ' . ($snap['error'] ?? '')];
        }

        /* 2. put the tables back */
        $pdo = db();
        $restored = [];
        try {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
            $pdo->beginTransaction();

            foreach ($data['tables'] as $table => $payload) {
                if (!preg_match('/^[a-z0-9_]+$/i', (string) $table) || in_array($table, self::SKIP, true)) {
                    continue;
                }
                $columns = array_values((array) ($payload['columns'] ?? []));
                $rows    = (array) ($payload['rows'] ?? []);
                if ($columns === []) {
                    continue;
                }
                foreach ($columns as $col) {
                    if (!preg_match('/^[a-z0-9_]+$/i', (string) $col)) {
                        continue 2;
                    }
                }

                $exists = (bool) $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table))->fetchColumn();
                if (!$exists) {
                    continue;
                }

                $pdo->exec('DELETE FROM `' . $table . '`');

                $placeholders = implode(', ', array_fill(0, count($columns), '?'));
                $insert = $pdo->prepare('INSERT INTO `' . $table . '` (`' . implode('`,`', $columns) . '`) VALUES (' . $placeholders . ')');
                foreach ($rows as $row) {
                    if (count($row) !== count($columns)) {
                        continue;
                    }
                    $insert->execute(array_values($row));
                }
                $restored[$table] = count($rows);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
            return ['ok' => false, 'error' => 'The restore failed and was rolled back: ' . $e->getMessage()];
        }

        /* 3. keep AUTO_INCREMENT ahead of the data we just restored. This runs
           outside the transaction because ALTER TABLE commits implicitly. Some
           tables (settings) have no `id` column, so check before querying. */
        foreach (array_keys($restored) as $table) {
            try {
                $hasId = (bool) $pdo->query('SHOW COLUMNS FROM `' . $table . '` LIKE ' . $pdo->quote('id'))->fetchColumn();
                if (!$hasId) {
                    continue;
                }
                $next = (int) $pdo->query('SELECT COALESCE(MAX(`id`), 0) + 1 FROM `' . $table . '`')->fetchColumn();
                if ($next > 1) {
                    $pdo->exec('ALTER TABLE `' . $table . '` AUTO_INCREMENT = ' . $next);
                }
            } catch (\Throwable) {
                /* cosmetic only - never fail a restore over this */
            }
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');

        /* 4. images, if this backup carries them */
        $withImages = str_ends_with($zipPath, '-full.zip');
        if ($withImages) {
            self::restoreImages($zipPath);
        }

        cache_flush();

        return ['ok' => true, 'restored' => $restored, 'snapshot' => (string) ($snap['file'] ?? '')];
    }

    private static function restoreImages(string $zipPath): void
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return;
        }
        $target = SEK_PUBLIC . '/uploads';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = (string) $zip->getNameIndex($i);
            if (!str_starts_with($entry, 'uploads/') || str_contains($entry, '..')) {
                continue;
            }
            $dest = $target . '/' . substr($entry, strlen('uploads/'));
            if (!is_dir(dirname($dest))) {
                mkdir(dirname($dest), 0775, true);
            }
            $stream = $zip->getStream($entry);
            if ($stream !== false) {
                file_put_contents($dest, stream_get_contents($stream));
                fclose($stream);
            }
        }
        $zip->close();
    }

    /** @return array<int,string> */
    private static function tables(PDO $pdo): array
    {
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        return array_values(array_filter($tables, static fn (string $t): bool => !in_array($t, self::SKIP, true)));
    }

    private static function toSql(array $dump, array $counts): string
    {
        $sql = "-- Sekunde FM backup, generated " . gmdate('c') . "\n";
        $sql .= "-- Restore with: mysql -u USER -p DATABASE < this-file.sql\n\n";
        $sql .= "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";

        foreach ($dump as $table => $payload) {
            $sql .= "-- ---------- {$table} ({$counts[$table]} rows)\n";
            $sql .= 'DROP TABLE IF EXISTS `' . $table . "`;\n";
            $create = db()->query('SHOW CREATE TABLE `' . $table . '`')->fetch(PDO::FETCH_NUM);
            $sql .= ($create[1] ?? '') . ";\n\n";

            foreach ($payload['rows'] as $row) {
                $values = [];
                foreach ($row as $value) {
                    if ($value === null) {
                        $values[] = 'NULL';
                    } elseif (is_int($value) || is_float($value)) {
                        $values[] = (string) $value;
                    } else {
                        $values[] = "'" . strtr((string) $value, [
                            '\\' => '\\\\', "'" => "\\'", "\n" => '\\n', "\r" => '\\r',
                            "\x00" => '\\0', "\x1a" => '\\Z',
                        ]) . "'";
                    }
                }
                $sql .= 'INSERT INTO `' . $table . '` (`' . implode('`,`', $payload['columns']) . '`) VALUES (' . implode(',', $values) . ");\n";
            }
            $sql .= "\n";
        }

        return $sql . "SET FOREIGN_KEY_CHECKS=1;\n";
    }

    /** Keep the newest backups and drop the rest, so the folder cannot grow forever. */
    private static function prune(): void
    {
        foreach (self::all() as $i => $b) {
            if ($i + 1 > self::KEEP) {
                @unlink(self::dir() . '/' . $b['file']);
            }
        }
    }

    public static function human(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1) . ' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024) . ' KB';
        }
        return $bytes . ' B';
    }
}
