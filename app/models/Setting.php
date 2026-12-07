<?php
declare(strict_types=1);

namespace App\Models;

final class Setting
{
    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $rows = db()->query('SELECT `key`, `value` FROM settings')->fetchAll();
        self::$cache = array_column($rows, 'value', 'key');
        return self::$cache;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $value = self::all()[$key] ?? null;
        return ($value === null || $value === '') ? $default : $value;
    }
}
