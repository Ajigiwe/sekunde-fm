<?php
declare(strict_types=1);

namespace App\Controllers\Front;

use App\Models\Category;
use App\Models\Post;
use App\Models\Setting;

final class ListenController
{
    public function index(): void
    {
        $ticker = Post::ticker(3);

        render('front/listen', [
            'stream'      => trim((string) Setting::get('stream_url', '')),
            'latest'      => Post::latest(6),
            'ticker'      => $ticker['items'],
            'tickerLabel' => $ticker['label'],
            'navCats'     => Category::withContent(),
            'seo'         => [
                'title'       => 'Listen Live — Sekunde FM',
                'description' => 'Stream Sekunde FM live. News, music and conversation from the Western Region of Ghana.',
                'canonical'   => url('listen/'),
            ],
        ]);
    }
}
