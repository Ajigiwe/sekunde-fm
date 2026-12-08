<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class Post
{
    /** Columns joined with category name, used by every front query. */
    private const SELECT = 'SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                                   u.name AS author_name, u.slug AS author_slug
                            FROM posts p
                            LEFT JOIN categories c ON c.id = p.category_id
                            LEFT JOIN users u ON u.id = p.author_id';

    public static function latest(int $limit = 10, int $offset = 0): array
    {
        $stmt = db()->prepare(self::SELECT . " WHERE p.status = 'published' AND p.published_at <= UTC_TIMESTAMP()
                              ORDER BY p.published_at DESC LIMIT :lim OFFSET :off");
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function byCategory(int $categoryId, int $limit = 4, int $offset = 0): array
    {
        $stmt = db()->prepare(self::SELECT . " WHERE p.status = 'published' AND p.published_at <= UTC_TIMESTAMP()
                              AND p.category_id = :cat ORDER BY p.published_at DESC LIMIT :lim OFFSET :off");
        $stmt->bindValue(':cat', $categoryId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function breaking(int $limit = 5): array
    {
        $stmt = db()->prepare(self::SELECT . " WHERE p.status = 'published' AND p.is_breaking = 1
                              ORDER BY p.published_at DESC LIMIT :lim");
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** Look up by date parts + slug, which keeps the WordPress permalink shape. */
    public static function findByDate(string $year, string $month, string $day, string $slug): ?array
    {
        $stmt = db()->prepare(self::SELECT . " WHERE p.slug = :slug AND p.status = 'published'
                              AND YEAR(p.published_at) = :y AND MONTH(p.published_at) = :m AND DAY(p.published_at) = :d
                              LIMIT 1");
        $stmt->execute([':slug' => $slug, ':y' => (int) $year, ':m' => (int) $month, ':d' => (int) $day]);
        return $stmt->fetch() ?: null;
    }

    public static function related(array $post, int $limit = 4): array
    {
        $stmt = db()->prepare(self::SELECT . " WHERE p.status = 'published' AND p.id <> :id
                              AND p.category_id = :cat AND p.published_at <= UTC_TIMESTAMP()
                              ORDER BY p.published_at DESC LIMIT :lim");
        $stmt->bindValue(':id', $post['id'], PDO::PARAM_INT);
        $stmt->bindValue(':cat', (int) $post['category_id'], PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * One paginated query for category / author / search listings.
     *
     * @param array{category?:int, author?:int, q?:string} $filters
     * @return array{items:array, total:int, page:int, pages:int, per:int}
     */
    public static function browse(array $filters, int $page = 1, int $per = 12): array
    {
        $where = ["p.status = 'published'", 'p.published_at <= UTC_TIMESTAMP()'];
        $bind = [];

        if (!empty($filters['category'])) {
            $where[] = 'p.category_id = :cat';
            $bind[':cat'] = (int) $filters['category'];
        }
        if (!empty($filters['author'])) {
            $where[] = 'p.author_id = :author';
            $bind[':author'] = (int) $filters['author'];
        }
        if (!empty($filters['q'])) {
            $where[] = '(p.title LIKE :q1 OR p.dek LIKE :q2 OR p.body LIKE :q3)';
            $term = '%' . $filters['q'] . '%';
            $bind[':q1'] = $term;
            $bind[':q2'] = $term;
            $bind[':q3'] = $term;
        }

        $clause = implode(' AND ', $where);

        $count = db()->prepare('SELECT COUNT(*) FROM posts p WHERE ' . $clause);
        $count->execute($bind);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $per));
        $page = max(1, min($page, $pages));

        $stmt = db()->prepare(self::SELECT . ' WHERE ' . $clause .
            ' ORDER BY p.published_at DESC LIMIT :lim OFFSET :off');
        foreach ($bind as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':lim', $per, PDO::PARAM_INT);
        $stmt->bindValue(':off', ($page - 1) * $per, PDO::PARAM_INT);
        $stmt->execute();

        return ['items' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages, 'per' => $per];
    }

    /** Previous/next story by publication date, for article footers. */
    public static function neighbours(array $post): array
    {
        $prev = db()->prepare(self::SELECT . " WHERE p.status = 'published' AND p.published_at < :d
                              ORDER BY p.published_at DESC LIMIT 1");
        $prev->execute([':d' => $post['published_at']]);

        $next = db()->prepare(self::SELECT . " WHERE p.status = 'published' AND p.published_at > :d
                              ORDER BY p.published_at ASC LIMIT 1");
        $next->execute([':d' => $post['published_at']]);

        return ['prev' => $prev->fetch() ?: null, 'next' => $next->fetch() ?: null];
    }

    /** Every published URL, for sitemaps. */
    public static function sitemapRows(int $limit = 0, int $offset = 0, ?string $since = null): array
    {
        $sql = "SELECT slug, title, image, published_at, updated_at FROM posts WHERE status = 'published'";
        $bind = [];
        if ($since !== null) {
            $sql .= ' AND published_at >= :since';
            $bind[':since'] = $since;
        }
        $sql .= ' ORDER BY published_at DESC';
        if ($limit > 0) {
            $sql .= ' LIMIT :lim OFFSET :off';
        }
        $stmt = db()->prepare($sql);
        foreach ($bind as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        if ($limit > 0) {
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** Most read, falling back to recency when nothing has views yet. */
    public static function mostRead(int $limit = 5): array
    {
        $stmt = db()->prepare(self::SELECT . " WHERE p.status = 'published' AND p.published_at <= UTC_TIMESTAMP()
                              ORDER BY p.views DESC, p.published_at DESC LIMIT :lim");
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function incrementViews(int $id): void
    {
        db()->prepare('UPDATE posts SET views = views + 1 WHERE id = :id')->execute([':id' => $id]);
    }

    /** Ticker feed: real breaking flags when they exist, otherwise the latest stories. */
    public static function ticker(int $limit = 3): array
    {
        $breaking = self::breaking($limit);
        return $breaking
            ? ['items' => $breaking, 'label' => 'Breaking']
            : ['items' => self::latest($limit), 'label' => 'Latest'];
    }

    public static function count(): int
    {
        return (int) db()->query("SELECT COUNT(*) FROM posts WHERE status = 'published'")->fetchColumn();
    }

    /* ---------- admin ---------- */

    public static function find(int $id): ?array
    {
        $stmt = db()->prepare(self::SELECT . ' WHERE p.id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /** @return array{items:array,total:int,page:int,pages:int} */
    public static function adminList(string $q = '', string $status = '', int $page = 1, int $per = 20): array
    {
        $where = ['1=1'];
        $bind = [];
        if ($q !== '') {
            $where[] = 'p.title LIKE :q';
            $bind[':q'] = '%' . $q . '%';
        }
        if (in_array($status, ['draft', 'published', 'scheduled'], true)) {
            $where[] = 'p.status = :st';
            $bind[':st'] = $status;
        }
        $clause = implode(' AND ', $where);

        $count = db()->prepare('SELECT COUNT(*) FROM posts p WHERE ' . $clause);
        $count->execute($bind);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $per));
        $page = max(1, min($page, $pages));

        $stmt = db()->prepare(self::SELECT . ' WHERE ' . $clause .
            ' ORDER BY p.published_at DESC, p.id DESC LIMIT :lim OFFSET :off');
        foreach ($bind as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', $per, PDO::PARAM_INT);
        $stmt->bindValue(':off', ($page - 1) * $per, PDO::PARAM_INT);
        $stmt->execute();

        return ['items' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public static function countsByStatus(): array
    {
        $rows = db()->query('SELECT status, COUNT(*) n FROM posts GROUP BY status')->fetchAll();
        $out = ['published' => 0, 'draft' => 0, 'scheduled' => 0];
        foreach ($rows as $r) {
            $out[$r['status']] = (int) $r['n'];
        }
        return $out;
    }

    public static function save(array $data, ?int $id = null): int
    {
        $fields = [
            'slug'            => $data['slug'],
            'title'           => $data['title'],
            'dek'             => $data['dek'] ?: null,
            'body'            => can('unfiltered_html') ? $data['body'] : sanitize_story_html($data['body']),
            'category_id'     => $data['category_id'] ?: null,
            'author_id'       => $data['author_id'] ?: null,
            'image'           => $data['image'] ?: null,
            'image_credit'    => $data['image_credit'] ?: null,
            'status'          => $data['status'],
            'is_breaking'     => (int) !empty($data['is_breaking']),
            'is_featured'     => (int) !empty($data['is_featured']),
            'seo_title'       => $data['seo_title'] ?: null,
            'seo_description' => $data['seo_description'] ?: null,
            'published_at'    => $data['published_at'] ?: null,
        ];

        if ($id !== null) {
            $sql = 'UPDATE posts SET ' . implode(', ', array_map(fn ($k) => "$k = :$k", array_keys($fields)))
                . ' WHERE id = :id';
            $stmt = db()->prepare($sql);
            $stmt->execute($fields + [':id' => $id]);
            return $id;
        }

        $sql = 'INSERT INTO posts (' . implode(', ', array_keys($fields)) . ')
                VALUES (:' . implode(', :', array_keys($fields)) . ')';
        db()->prepare($sql)->execute($fields);
        return (int) db()->lastInsertId();
    }

    public static function delete(int $id): void
    {
        db()->prepare('DELETE FROM posts WHERE id = :id')->execute([':id' => $id]);
    }

    /** Distinct published years/months already used, handy for date previews. */
    public static function slugExists(string $slug, ?string $publishedAt, ?int $ignoreId = null): bool
    {
        $stmt = db()->prepare(
            'SELECT COUNT(*) FROM posts WHERE slug = :slug
             AND COALESCE(published_at, \'1970-01-01\') = COALESCE(:pub, \'1970-01-01\')
             AND (:ign1 IS NULL OR id <> :ign2)'
        );
        $stmt->execute([':slug' => $slug, ':pub' => $publishedAt, ':ign1' => $ignoreId, ':ign2' => $ignoreId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    /** Permalink identical to the old WordPress URL. */
    public static function permalink(array $post): string
    {
        $ts = strtotime(($post['published_at'] ?? 'now') . ' UTC');
        return url(sprintf('%s/%s/%s/%s/', date('Y', $ts), date('m', $ts), date('d', $ts), $post['slug']));
    }
}
