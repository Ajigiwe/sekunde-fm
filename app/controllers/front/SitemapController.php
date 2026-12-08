<?php
declare(strict_types=1);

namespace App\Controllers\Front;

use App\Models\Category;
use App\Models\Page;
use App\Models\Post;
use App\Models\Setting;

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
            $entry = [
                'loc'        => Post::permalink(['slug' => $row['slug'], 'published_at' => $row['published_at']]),
                'lastmod'    => (new \DateTimeImmutable($row['updated_at'], new \DateTimeZone('UTC')))->format(DATE_ATOM),
                'priority'   => '0.8',
                'changefreq' => 'weekly',
            ];
            if (!empty($row['image']) && !str_starts_with((string) $row['image'], 'remote:')) {
                $entry['image'] = [
                    'loc' => media_url($row['image']),
                    'title' => (string) ($row['title'] ?? ''),
                ];
            }
            $urls[] = $entry;
        }

        header('Content-Type: application/xml; charset=utf-8');
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . PHP_EOL;
        echo '        xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . PHP_EOL;
        foreach ($urls as $u) {
            echo "  <url>\n    <loc>" . htmlspecialchars($u['loc'], ENT_XML1) . "</loc>\n";
            if (!empty($u['lastmod'])) {
                echo '    <lastmod>' . $u['lastmod'] . "</lastmod>\n";
            }
            if (!empty($u['image'])) {
                echo "    <image:image>\n";
                echo '      <image:loc>' . htmlspecialchars($u['image']['loc'], ENT_XML1) . "</image:loc>\n";
                if ($u['image']['title'] !== '') {
                    echo '      <image:title>' . htmlspecialchars($u['image']['title'], ENT_XML1) . "</image:title>\n";
                }
                echo "    </image:image>\n";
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

    /**
     * /feed/ — RSS 2.0. Read by feed readers, aggregators and news crawlers, and
     * the cheapest way to give a station a second discovery channel.
     */
    public function feed(): void
    {
        $items = Post::latest(30);
        $site = (string) (Setting::get('site_name') ?? 'Sekunde FM');
        $tagline = (string) (Setting::get('tagline') ?? '');

        header('Content-Type: application/rss+xml; charset=utf-8');
        echo '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
        echo '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">' . PHP_EOL;
        echo '  <channel>' . PHP_EOL;
        echo '    <title>' . htmlspecialchars($site, ENT_XML1) . '</title>' . PHP_EOL;
        echo '    <link>' . htmlspecialchars(url('/'), ENT_XML1) . '</link>' . PHP_EOL;
        echo '    <description>' . htmlspecialchars($tagline !== '' ? $tagline : 'News from Ghana', ENT_XML1) . '</description>' . PHP_EOL;
        echo '    <language>en</language>' . PHP_EOL;
        echo '    <atom:link href="' . htmlspecialchars(url('feed/'), ENT_XML1) . '" rel="self" type="application/rss+xml"/>' . PHP_EOL;
        if ($items !== []) {
            $last = new \DateTimeImmutable((string) ($items[0]['updated_at'] ?? $items[0]['published_at']), new \DateTimeZone('UTC'));
            echo '    <lastBuildDate>' . $last->format(DATE_RSS) . '</lastBuildDate>' . PHP_EOL;
        }
        foreach ($items as $p) {
            $link = Post::permalink($p);
            echo '    <item>' . PHP_EOL;
            echo '      <title>' . htmlspecialchars((string) $p['title'], ENT_XML1) . '</title>' . PHP_EOL;
            echo '      <link>' . htmlspecialchars($link, ENT_XML1) . '</link>' . PHP_EOL;
            echo '      <guid isPermaLink="true">' . htmlspecialchars($link, ENT_XML1) . '</guid>' . PHP_EOL;
            echo '      <pubDate>' . (new \DateTimeImmutable((string) $p['published_at'], new \DateTimeZone('UTC')))->format(DATE_RSS) . '</pubDate>' . PHP_EOL;
            if (!empty($p['category_name'])) {
                echo '      <category>' . htmlspecialchars((string) $p['category_name'], ENT_XML1) . '</category>' . PHP_EOL;
            }
            echo '      <description>' . htmlspecialchars(excerpt_of((string) ($p['dek'] ?? $p['body']), 300), ENT_XML1) . '</description>' . PHP_EOL;
            if (!empty($p['image']) && !str_starts_with((string) $p['image'], 'remote:')) {
                echo '      <enclosure url="' . htmlspecialchars(media_url($p['image']), ENT_XML1) . '" type="image/webp" length="0"/>' . PHP_EOL;
            }
            echo '    </item>' . PHP_EOL;
        }
        echo '  </channel>' . PHP_EOL . '</rss>';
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
