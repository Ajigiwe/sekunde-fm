<?php
declare(strict_types=1);

namespace App\Controllers\Front;

use App\Models\Category;
use App\Models\Page;
use App\Models\Post;

final class PageController
{
    public function show(array $args): void
    {
        $page = Page::findBySlug($args['slug'] ?? '');
        if (!$page) {
            redirect_if_mapped('/page/' . ($args['slug'] ?? '') . '/');
            abort(404);
        }

        $ticker = Post::ticker(3);

        render('front/page', [
            'page'        => $page,
            'latest'      => Post::latest(5),
            'ticker'      => $ticker['items'],
            'tickerLabel' => $ticker['label'],
            'navCats'     => Category::withContent(),
            'seo'         => [
                'title'       => $page['seo_title'] ?: ($page['title'] . ' — Sekunde FM'),
                'description' => $page['seo_description'] ?: excerpt_of($page['body'], 155),
                'canonical'   => url('page/' . $page['slug'] . '/'),
            ],
        ]);
    }
}
