<?php
declare(strict_types=1);

namespace App\Controllers\Front;

use App\Models\Category;
use App\Models\Post;

final class ArticleController
{
    public function show(array $args): void
    {
        $post = Post::findByDate($args['yyyy'], $args['mm'], $args['dd'], $args['slug']);
        if (!$post) {
            redirect_if_mapped('/' . $args['yyyy'] . '/' . $args['mm'] . '/' . $args['dd'] . '/' . $args['slug'] . '/');
            abort(404);
        }

        /* Count a read once per session per article. */
        $seen = $_SESSION['seen'] ?? [];
        if (!isset($seen[$post['id']])) {
            Post::incrementViews((int) $post['id']);
            $seen[$post['id']] = true;
            $_SESSION['seen'] = $seen;
        }

        /* Tells the front controller which story this hit belongs to (traffic log). */
        $GLOBALS['sek_visit_post_id'] = (int) $post['id'];

        $ticker = Post::ticker(3);

        render('front/article', [
            'post'        => $post,
            'related'     => Post::related($post, 4),
            'mostRead'    => Post::mostRead(5),
            'ticker'      => $ticker['items'],
            'tickerLabel' => $ticker['label'],
            'navCats'     => Category::withContent(),
            'seo'         => [
                'title'       => $post['seo_title'] ?: ($post['title'] . ' — Sekunde FM'),
                'description' => $post['seo_description'] ?: excerpt_of($post['dek'] ?? $post['body'], 155),
                'canonical'   => Post::permalink($post),
                'image'       => $post['image'] && !str_starts_with($post['image'], 'remote:') ? media_url($post['image']) : null,
                'type'        => 'article',
                'published'   => $post['published_at'],
                'modified'    => $post['updated_at'],
                'section'     => $post['category_name'] ?? null,
                'image_alt'   => $post['title'],
                'schema'      => $this->schema($post),
                'breadcrumbs' => [
                    'Home' => url('/'),
                    ($post['category_name'] ?? 'News') => !empty($post['category_slug'])
                        ? url('category/' . $post['category_slug'] . '/')
                        : url('/'),
                    $post['title'] => Post::permalink($post),
                ],
            ],
        ]);
    }

    private function schema(array $post): string
    {
        $data = [
            '@context'         => 'https://schema.org',
            '@type'            => 'NewsArticle',
            'headline'         => $post['title'],
            'description'      => excerpt_of($post['dek'] ?? $post['body'], 160),
            'datePublished'    => (new \DateTimeImmutable($post['published_at'], new \DateTimeZone('UTC')))->format(DATE_ATOM),
            'dateModified'     => (new \DateTimeImmutable($post['updated_at'], new \DateTimeZone('UTC')))->format(DATE_ATOM),
            'author'           => ['@type' => 'Person', 'name' => $post['author_name'] ?? 'Sekunde FM'],
            'publisher'        => [
                '@type' => 'Organization',
                'name'  => 'Sekunde FM',
                'url'   => url('/'),
                'logo'  => [
                    '@type'  => 'ImageObject',
                    'url'    => url('assets/img/logo-1024.png'),
                    'width'  => 1024,
                    'height' => 717,
                ],
            ],
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => Post::permalink($post)],
        ];
        if (!empty($post['image']) && !str_starts_with($post['image'], 'remote:')) {
            $data['image'] = [media_url($post['image'])];
        }
        return (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    }
}
