<?php
declare(strict_types=1);

namespace App\Controllers\Front;

use App\Models\Category;
use App\Models\Post;

final class AuthorController
{
    public function show(array $args): void
    {
        $slug = $args['slug'] ?? '';
        $stmt = db()->prepare('SELECT * FROM users WHERE slug = :slug LIMIT 1');
        $stmt->execute([':slug' => $slug]);
        $author = $stmt->fetch();
        if (!$author) {
            abort(404);
        }

        $page = max(1, (int) ($args['page'] ?? 1));
        $result = Post::browse(['author' => (int) $author['id']], $page);
        $ticker = Post::ticker(3);

        render('front/author', [
            'author'      => $author,
            'posts'       => $result['items'],
            'page'        => $result['page'],
            'pages'       => $result['pages'],
            'total'       => $result['total'],
            'basePath'    => 'author/' . $author['slug'] . '/',
            'ticker'      => $ticker['items'],
            'tickerLabel' => $ticker['label'],
            'navCats'     => Category::withContent(),
            'seo'         => [
                'title'       => $author['name'] . ' — Sekunde FM',
                'description' => $author['bio'] ?: ('Stories filed by ' . $author['name'] . ' for Sekunde FM.'),
                'canonical'   => url('author/' . $author['slug'] . '/'),
                'robots'      => 'noindex,follow',
            ],
        ]);
    }
}
