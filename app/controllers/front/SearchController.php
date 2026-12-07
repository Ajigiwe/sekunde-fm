<?php
declare(strict_types=1);

namespace App\Controllers\Front;

use App\Models\Category;
use App\Models\Post;

final class SearchController
{
    public function index(array $args): void
    {
        $q = trim((string) ($_GET['q'] ?? ''));
        $q = mb_substr($q, 0, 80);
        $page = max(1, (int) ($args['page'] ?? ($_GET['page'] ?? 1)));

        $result = $q !== ''
            ? Post::browse(['q' => $q], $page, 12)
            : ['items' => [], 'total' => 0, 'page' => 1, 'pages' => 1];

        $ticker = Post::ticker(3);

        render('front/search', [
            'q'           => $q,
            'posts'       => $result['items'],
            'page'        => $result['page'],
            'pages'       => $result['pages'],
            'total'       => $result['total'],
            'basePath'    => 'search/?q=' . rawurlencode($q),
            'queryString' => rawurlencode($q),
            'ticker'      => $ticker['items'],
            'tickerLabel' => $ticker['label'],
            'navCats'     => Category::withContent(),
            'seo'         => [
                'title'       => ($q !== '' ? 'Search: ' . $q : 'Search') . ' — Sekunde FM',
                'description' => 'Search Sekunde FM news, politics, business and sport.',
                'canonical'   => url('search/') . ($q !== '' ? '?q=' . rawurlencode($q) : ''),
                'robots'      => 'noindex,follow',
            ],
        ]);
    }
}
