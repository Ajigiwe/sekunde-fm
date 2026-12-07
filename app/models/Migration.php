<?php
declare(strict_types=1);

namespace App\Models;

use PDOException;

/**
 * Schema migrations for the deploy engine.
 *
 * SQL files live in app/migrations and run in filename order. Each result is recorded
 * in schema_migrations as applied or failed, so:
 *   - a deploy that ships a column can be finished from the same screen;
 *   - a file that failed keeps showing as pending until it succeeds;
 *   - an existing install is baselined once, not on every page load.
 */
final class Migration
{
    private const DIR = SEK_APP . '/migrations';

    /* ---------- state ---------- */

    /** @return array<int,string> filenames, oldest first */
    public static function files(): array
    {
        $files = glob(self::DIR . '/*.sql') ?: [];
        $names = array_map(static fn (string $p): string => basename($p), $files);
        sort($names, SORT_STRING);
        return $names;
    }

    /** @return array<string,string> name => applied_at */
    public static function applied(): array
    {
        self::bootstrap();
        try {
            $rows = db()->query("SELECT name, applied_at FROM schema_migrations WHERE status = 'applied'")->fetchAll();
            return array_column($rows, 'applied_at', 'name');
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<string,string> name => last error */
    public static function failed(): array
    {
        self::bootstrap();
        try {
            $rows = db()->query("SELECT name, last_error FROM schema_migrations WHERE status = 'failed'")->fetchAll();
            return array_column($rows, 'last_error', 'name');
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<int,string> files with no successful run yet */
    public static function pending(): array
    {
        $applied = self::applied();
        return array_values(array_filter(self::files(), static fn (string $f): bool => !isset($applied[$f])));
    }

    /* ---------- table ---------- */

    private static function bootstrap(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        try {
            db()->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
                name       VARCHAR(191) NOT NULL PRIMARY KEY,
                status     ENUM('applied','failed') NOT NULL DEFAULT 'applied',
                statements INT UNSIGNED NOT NULL DEFAULT 0,
                last_error VARCHAR(255) NULL,
                applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (\Throwable $e) {
            error_log('migrations table: ' . $e->getMessage());
            return;
        }

        /* One-time baseline: an install that already has the schema (imported by hand or
           deployed before this engine existed) must not re-run its history. This happens
           once and is remembered, so it can never mask a later failure. */
        try {
            if (Setting::get('migrations_baselined') === '1') {
                return;
            }
            $count = (int) db()->query('SELECT COUNT(*) FROM schema_migrations')->fetchColumn();
            if ($count === 0) {
                foreach (self::files() as $file) {
                    $sql = (string) @file_get_contents(self::DIR . '/' . $file);
                    if ($sql !== '' && self::schemaPresent($sql)) {
                        self::record($file, 0, 'applied');
                    }
                }
            }
            db()->prepare('INSERT INTO settings (`key`, `value`) VALUES (:k, :v)
                           ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)')
                ->execute([':k' => 'migrations_baselined', ':v' => '1']);
        } catch (\Throwable $e) {
            error_log('migrations baseline: ' . $e->getMessage());
        }
    }

    /** Does the schema this file creates already exist? */
    private static function schemaPresent(string $sql): bool
    {
        preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([a-z0-9_]+)`?/i', $sql, $m);
        $tables = array_unique($m[1] ?? []);
        $hasTable = db()->prepare('SELECT 1 FROM information_schema.TABLES
                                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t LIMIT 1');
        foreach ($tables as $table) {
            $hasTable->execute([':t' => $table]);
            if (!$hasTable->fetchColumn()) {
                return false;
            }
        }
        preg_match_all('/ALTER\s+TABLE\s+`?([a-z0-9_]+)`?\s+ADD\s+(?:COLUMN\s+)?`?([a-z0-9_]+)`?/i', $sql, $m2, PREG_SET_ORDER);
        $hasColumn = db()->prepare('SELECT 1 FROM information_schema.COLUMNS
                                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c LIMIT 1');
        foreach ($m2 as $alter) {
            $hasColumn->execute([':t' => $alter[1], ':c' => $alter[2]]);
            if (!$hasColumn->fetchColumn()) {
                return false;
            }
        }
        return $tables !== [] || !empty($m2);
    }

    private static function record(string $file, int $statements, string $status, ?string $error = null): void
    {
        try {
            db()->prepare('INSERT INTO schema_migrations (name, status, statements, last_error)
                           VALUES (:n, :s, :st, :e)
                           ON DUPLICATE KEY UPDATE status = VALUES(status), statements = VALUES(statements),
                                                   last_error = VALUES(last_error)')
                ->execute([':n' => $file, ':s' => $status, ':st' => $statements,
                           ':e' => $error !== null ? mb_substr($error, 0, 255) : null]);
        } catch (\Throwable $e) {
            error_log('migration record failed for ' . $file . ': ' . $e->getMessage());
        }
    }

    /* ---------- running ---------- */

    /** @return array{ok:bool,ran:array<int,string>,skipped:array<int,string>,error?:string} */
    public static function runPending(): array
    {
        $ran = [];
        $skipped = [];
        foreach (self::pending() as $file) {
            $result = self::runFile($file);
            if (!$result['ok']) {
                return ['ok' => false, 'ran' => $ran, 'skipped' => $skipped,
                        'error' => $file . ': ' . $result['error']];
            }
            $ran[] = $file;
            if (!empty($result['skipped'])) {
                $skipped[] = $file;
            }
        }
        return ['ok' => true, 'ran' => $ran, 'skipped' => $skipped];
    }

    /** @return array{ok:bool,statements:int,skipped?:bool,error?:string} */
    public static function runFile(string $file): array
    {
        if (!preg_match('/^[A-Za-z0-9._-]+\.sql$/', $file)) {
            return ['ok' => false, 'statements' => 0, 'error' => 'invalid file name'];
        }
        $path = self::DIR . '/' . $file;
        if (!is_file($path)) {
            return ['ok' => false, 'statements' => 0, 'error' => 'file not found'];
        }
        self::bootstrap();

        $statements = self::split((string) file_get_contents($path));
        $executed = 0;
        $tolerated = 0;

        foreach ($statements as $sql) {
            try {
                db()->exec($sql);
                $executed++;
            } catch (PDOException $e) {
                if (self::isIdempotent($e)) {
                    $tolerated++;
                    continue;
                }
                $message = self::cleanError($e);
                self::record($file, $executed, 'failed', $message);
                return ['ok' => false, 'statements' => $executed, 'error' => $message];
            }
        }

        self::record($file, $executed, 'applied');
        return ['ok' => true, 'statements' => $executed, 'skipped' => $tolerated > 0];
    }

    /** Errors that mean "this was already done", not "this failed". */
    private static function isIdempotent(PDOException $e): bool
    {
        $code = (int) ($e->errorInfo[1] ?? 0);
        $message = strtolower($e->getMessage());
        if (in_array($code, [1050, 1060, 1061, 1091, 1826], true)) {
            return true;
        }
        foreach (['already exists', 'duplicate column', 'duplicate entry', 'duplicate key name', "can't drop"] as $needle) {
            if (str_contains($message, $needle)) {
                return true;
            }
        }
        return false;
    }

    private static function cleanError(PDOException $e): string
    {
        $msg = preg_replace('/^SQLSTATE\[[A-Z0-9]+\]:[^:]*:\s*\d*\s*/i', '', $e->getMessage()) ?? $e->getMessage();
        return mb_substr(trim($msg), 0, 200);
    }

    /**
     * Split a .sql file into statements, respecting quotes and comments so a semicolon
     * inside a page body or a `-- note` line cannot break the file apart.
     *
     * @return array<int,string>
     */
    public static function split(string $sql): array
    {
        $out = [];
        $buf = '';
        $len = strlen($sql);
        $quote = null;

        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];

            if ($quote !== null) {
                $buf .= $ch;
                if ($ch === '\\' && $i + 1 < $len) {
                    $buf .= $sql[++$i];
                    continue;
                }
                if ($ch === $quote) {
                    $quote = null;
                }
                continue;
            }

            if (($ch === '-' && ($sql[$i + 1] ?? '') === '-') || $ch === '#') {
                while ($i < $len && $sql[$i] !== "\n") {
                    $i++;
                }
                $buf .= "\n";
                continue;
            }
            if ($ch === '/' && ($sql[$i + 1] ?? '') === '*') {
                $i += 2;
                while ($i < $len - 1 && !($sql[$i] === '*' && $sql[$i + 1] === '/')) {
                    $i++;
                }
                $i++;
                continue;
            }
            if ($ch === "'" || $ch === '"' || $ch === '`') {
                $quote = $ch;
                $buf .= $ch;
                continue;
            }
            if ($ch === ';') {
                $trimmed = trim($buf);
                if ($trimmed !== '') {
                    $out[] = $trimmed;
                }
                $buf = '';
                continue;
            }
            $buf .= $ch;
        }

        $trimmed = trim($buf);
        if ($trimmed !== '') {
            $out[] = $trimmed;
        }
        return $out;
    }
}
