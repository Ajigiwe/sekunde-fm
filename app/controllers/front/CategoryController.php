<?php
declare(strict_types=1);

namespace App\Controllers\Front;

use App\Models\Category;
use App\Models\Post;
use App\Models\Setting;

final class CategoryController
{
    public function show(array $args): void
    {
        $category = Category::findBySlug($args['slug'] ?? '');
        if (!$category) {
            redirect_if_mapped('/category/' . ($args['slug'] ?? '') . '/');
            abort(404);
        }

        $page = max(1, (int) ($args['page'] ?? 1));
        $result = Post::browse(['category' => (int) $category['id']], $page);
        $ticker = Post::ticker(3);

        $canonical = url('category/' . $category['slug'] . '/') . ($result['page'] > 1 ? 'page/' . $result['page'] . '/' : '');

        render('front/category', [
            'category'    => $category,
            'posts'       => $result['items'],
            'page'        => $result['page'],
            'pages'       => $result['pages'],
            'total'       => $result['total'],
            'basePath'    => 'category/' . $category['slug'] . '/',
            'lead'        => $result['page'] === 1 ? ($result['items'][0] ?? null) : null,
            'rest'        => $result['page'] === 1 ? array_slice($result['items'], 1) : $result['items'],
            'mostRead'    => Post::mostRead(5),
            'ticker'      => $ticker['items'],
            'tickerLabel' => $ticker['label'],
            'navCats'     => Category::withContent(),
            'activeCat'   => $category['slug'],
            'seo'         => [
                'title'       => $category['name'] . ' — Sekunde FM' . ($result['page'] > 1 ? ' (page ' . $result['page'] . ')' : ''),
                'description' => $category['description'] ?: ('Latest ' . strtolower($category['name']) . ' news and analysis from Sekunde FM.'),
                'canonical'   => $canonical,
                'robots'      => $result['page'] > 1 ? 'noindex,follow' : 'index,follow',
            ],
        ]);
    }
}
