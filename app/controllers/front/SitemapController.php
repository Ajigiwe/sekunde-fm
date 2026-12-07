<?php
declare(strict_types=1);

namespace App\Controllers\Front;

use App\Models\Category;
use App\Models\Page;
use App\Models\Post;

final class SitemapController
{
    /** /sitemap.xml — every published URL, one file (122 now, fine to ~50k). */
    public function index(): void
    {
        $urls = [];
        $urls[] = ['loc' => url('/'), 'priority' => '1.0', 'changefreq' => 'hourly'];

        foreach (Category::withContent() as $cat) {
            $urls[] = [
                'loc'        => url('category/' . $cat['slug'] . '/'),
                'priority'   => '0.7',
                'changefreq' => 'daily',
            ];
        }
        foreach (Page::all() as $page) {
            $urls[] = ['loc' => url('page/' . $page['slug'] . '/'), 'priority' => '0.3', 'changefreq' => 'monthly'];
        }
        foreach (Post::sitemapRows() as $row) {
            $urls[] = [
                'loc'        => Post::permalink(['slug' => $row['slug'], 'published_at' => $row['published_at']]),
                'lastmod'    => (new \DateTimeImmutable($row['updated_at'], new \DateTimeZone('UTC')))->format(DATE_ATOM),
                'priority'   => '0.8',
                'changefreq' => 'weekly',
            ];
        }

        header('Content-Type: application/xml; charset=utf-8');
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $u) {
            echo "  <url>\n    <loc>" . htmlspecialchars($u['loc'], ENT_XML1) . "</loc>\n";
            if (!empty($u['lastmod'])) {
                echo '    <lastmod>' . $u['lastmod'] . "</lastmod>\n";
            }
            echo '    <changefreq>' . $u['changefreq'] . "</changefreq>\n";
            echo '    <priority>' . $u['priority'] . "</priority>\n  </url>\n";
        }
        echo '</urlset>';
    }

    /** /news-sitemap.xml — Google News window: last 48 hours. */
    public function news(): void
    {
        $since = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->modify('-48 hours')->format('Y-m-d H:i:s');
        $rows = Post::sitemapRows(1000, 0, $since);

        header('Content-Type: application/xml; charset=utf-8');
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . "\n";
        echo '        xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . "\n";
        foreach ($rows as $row) {
            $published = (new \DateTimeImmutable($row['published_at'], new \DateTimeZone('UTC')))->format(DATE_ATOM);
            echo "  <url>\n";
            echo '    <loc>' . htmlspecialchars(Post::permalink(['slug' => $row['slug'], 'published_at' => $row['published_at']]), ENT_XML1) . "</loc>\n";
            echo "    <news:news>\n";
            echo "      <news:publication>\n        <news:name>Sekunde FM</news:name>\n        <news:language>en</news:language>\n      </news:publication>\n";
            echo '      <news:publication_date>' . $published . "</news:publication_date>\n";
            echo "    </news:news>\n";
            echo "  </url>\n";
        }
        echo '</urlset>';
    }

    public function robots(): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        echo "User-agent: *\n";
        echo "Disallow: /admin/\n";
        echo "Disallow: /search\n";
        echo 'Allow: /' . "\n\n";
        echo 'Sitemap: ' . url('sitemap.xml') . "\n";
        echo 'Sitemap: ' . url('news-sitemap.xml') . "\n";
    }
}
