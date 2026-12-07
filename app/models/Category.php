<?php
declare(strict_types=1);

namespace App\Models;

final class Category
{
    public static function active(): array
    {
        $sql = "SELECT c.*, COUNT(p.id) AS post_count
                FROM categories c
                LEFT JOIN posts p ON p.category_id = c.id AND p.status = 'published'
                WHERE c.is_active = 1
                GROUP BY c.id
                ORDER BY c.position ASC, c.name ASC";
        return db()->query($sql)->fetchAll();
    }

    /** Categories worth showing in navigation and rails (have content). */
    public static function withContent(int $minimum = 1): array
    {
        return array_values(array_filter(
            self::active(),
            static fn (array $c): bool => (int) $c['post_count'] >= $minimum
        ));
    }

    public static function findBySlug(string $slug): ?array
    {
        $stmt = db()->prepare('SELECT * FROM categories WHERE slug = :slug AND is_active = 1 LIMIT 1');
        $stmt->execute([':slug' => $slug]);
        return $stmt->fetch() ?: null;
    }

    public static function countFor(int $categoryId): int
    {
        $stmt = db()->prepare("SELECT COUNT(*) FROM posts WHERE category_id = :id AND status = 'published'");
        $stmt->execute([':id' => $categoryId]);
        return (int) $stmt->fetchColumn();
    }
}
