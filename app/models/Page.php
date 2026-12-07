<?php
declare(strict_types=1);

namespace App\Models;

final class Page
{
    public static function findBySlug(string $slug): ?array
    {
        $stmt = db()->prepare('SELECT * FROM pages WHERE slug = :slug AND is_active = 1 LIMIT 1');
        $stmt->execute([':slug' => $slug]);
        return $stmt->fetch() ?: null;
    }

    public static function all(): array
    {
        return db()->query('SELECT slug, title FROM pages WHERE is_active = 1 ORDER BY id')->fetchAll();
    }
}
