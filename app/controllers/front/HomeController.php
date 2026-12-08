<?php
declare(strict_types=1);

namespace App\Controllers\Front;

use App\Models\Category;
use App\Models\Post;
use App\Models\Setting;

final class HomeController
{
    public function index(): void
    {
        $latest = Post::latest(14);
        $lead = array_shift($latest) ?: null;
        $secondary = array_slice($latest, 0, 2);
        $rest = array_slice($latest, 2, 9);

        /* Section strips: a lead story plus a list, like the reference layout. */
        $strips = [];
        foreach (['business', 'politics', 'news', 'sports'] as $slug) {
            $cat = Category::findBySlug($slug);
            if (!$cat || Category::countFor((int) $cat['id']) === 0) {
                continue;
            }
            $posts = Post::byCategory((int) $cat['id'], 4);
            $strips[] = [
                'category' => $cat,
                'lead'     => array_shift($posts),
                'items'    => $posts,
            ];
        }

        $ticker = Post::ticker(3);

        render('front/home', [
            'lead'        => $lead,
            'secondary'   => $secondary,
            'rest'        => $rest,
            'strips'      => $strips,
            'mostRead'    => Post::mostRead(5),
            'ticker'      => $ticker['items'],
            'tickerLabel' => $ticker['label'],
            'navCats'     => Category::withContent(),
            'seo'         => [
                'title'       => 'Sekunde FM — ' . (Setting::get('tagline') ?? 'News from Ghana'),
                'description' => 'Breaking news, business, politics and sports from Ghana. Sekunde FM informs, educates and entertains.',
                'canonical'   => url('/'),
                'schema'      => json_encode([
                    '@context' => 'https://schema.org',
                    '@graph'   => [
                        [
                            '@type'  => 'Organization',
                            '@id'    => url('/') . '#organization',
                            'name'   => 'Sekunde FM',
                            'url'    => url('/'),
                            'slogan' => Setting::get('tagline'),
                            'sameAs' => array_values(array_filter([
                                (string) Setting::get('social_facebook'),
                                (string) Setting::get('social_x'),
                                (string) Setting::get('social_instagram'),
                                (string) Setting::get('social_youtube'),
                                (string) Setting::get('social_tiktok'),
                                (string) Setting::get('social_whatsapp'),
                            ], static fn (string $u): bool => preg_match('#^https?://#i', $u) === 1)),
                            'logo'   => [
                                '@type'  => 'ImageObject',
                                'url'    => url('assets/img/logo-1024.png'),
                                'width'  => 1024,
                                'height' => 717,
                            ],
                        ],
                        [
                            '@type'           => 'WebSite',
                            '@id'             => url('/') . '#website',
                            'name'            => 'Sekunde FM',
                            'url'             => url('/'),
                            'inLanguage'      => 'en',
                            'publisher'       => ['@id' => url('/') . '#organization'],
                            'potentialAction' => [
                                '@type'       => 'SearchAction',
                                'target'      => [
                                    '@type'       => 'EntryPoint',
                                    'urlTemplate' => url('search/') . '?q={search_term_string}',
                                ],
                                'query-input' => 'required name=search_term_string',
                            ],
                        ],
                    ],
                ], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP),
            ],
        ]);
    }
}
