<?php
/** @var array $settings */
/** @var array $seo */
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(seo_title($seo['title'] ?? ($settings['site_name'] ?? 'Sekunde FM'))) ?></title>
<meta name="description" content="<?= e($seo['description'] ?? '') ?>">
<meta name="robots" content="<?= e($seo['robots'] ?? 'index,follow,max-image-preview:large') ?>">
<link rel="canonical" href="<?= e($seo['canonical'] ?? url('/')) ?>">
<meta property="og:site_name" content="<?= e($settings['site_name'] ?? 'Sekunde FM') ?>">
<meta property="og:title" content="<?= e(seo_title($seo['title'] ?? '')) ?>">
<meta property="og:description" content="<?= e($seo['description'] ?? '') ?>">
<meta property="og:type" content="<?= e($seo['type'] ?? 'website') ?>">
<meta property="og:url" content="<?= e($seo['canonical'] ?? url('/')) ?>">
<?php $ogImage = $seo['image'] ?? url('assets/img/og-default.jpg'); ?>
<meta property="og:image" content="<?= e($ogImage) ?>">
<meta property="og:image:alt" content="<?= e($seo['image_alt'] ?? ($seo['title'] ?? 'Sekunde FM')) ?>">
<?php if (empty($seo['image'])): ?>
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<?php endif; ?>
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:image" content="<?= e($ogImage) ?>">
<?php if (!empty($seo['published'])): ?>
<meta property="article:published_time" content="<?= e((new DateTimeImmutable($seo['published'], new DateTimeZone('UTC')))->format(DATE_ATOM)) ?>">
<?php endif; ?>
<?php if (!empty($seo['modified'])): ?>
<meta property="article:modified_time" content="<?= e((new DateTimeImmutable($seo['modified'], new DateTimeZone('UTC')))->format(DATE_ATOM)) ?>">
<?php endif; ?>
<?php if (!empty($seo['section'])): ?>
<meta property="article:section" content="<?= e($seo['section']) ?>">
<?php endif; ?>
<link rel="alternate" type="application/rss+xml" title="Sekunde FM — latest stories" href="<?= url('feed/') ?>">
<?php /* PNG first: it is the format no browser argues with. The .ico is versioned by
         filename because a path that once returned 404 stays poisoned in some
         icon caches for months. */ ?>
<link rel="icon" type="image/png" sizes="32x32" href="<?= asset('img/favicon-32.png') ?>">
<link rel="icon" type="image/png" sizes="16x16" href="<?= asset('img/favicon-16.png') ?>">
<link rel="icon" type="image/svg+xml" href="<?= asset('img/favicon.svg') ?>">
<link rel="icon" href="<?= root_asset('favicon-2026.ico') ?>" sizes="16x16 32x32 48x48">
<link rel="shortcut icon" href="<?= root_asset('favicon-2026.ico') ?>">
<link rel="apple-touch-icon" sizes="180x180" href="<?= asset('img/apple-touch-icon.png') ?>">
<link rel="mask-icon" href="<?= asset('img/favicon.svg') ?>" color="#001428">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<script nonce="<?= csp_nonce() ?>">
  document.documentElement.className += ' js';
  /* safety net: if app.js never runs, reveal animations must not hide content */
  setTimeout(function () {
    if (!document.documentElement.hasAttribute('data-app')) {
      document.documentElement.classList.remove('js');
    }
  }, 1800);
</script>
<?php if (!empty($seo['schema'])): ?>
<script type="application/ld+json" nonce="<?= csp_nonce() ?>"><?= $seo['schema'] ?></script>
<?php endif; ?>
<?php if (!empty($seo['breadcrumbs'])): ?>
<script type="application/ld+json" nonce="<?= csp_nonce() ?>"><?= breadcrumb_schema($seo['breadcrumbs']) ?></script>
<?php endif; ?>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<?php view_partial('header', [
    'navCats'     => $navCats ?? [],
    'settings'    => $settings ?? [],
    'seo'         => $seo ?? [],
    'ticker'      => $ticker ?? [],
    'tickerLabel' => $tickerLabel ?? 'Latest',
]); ?>

<main id="main">
<?= $content ?>
</main>

<?php view_partial('footer', ['navCats' => $navCats ?? [], 'settings' => $settings ?? []]); ?>
<button class="totop" id="totop" type="button" aria-label="Back to top">&uarr;</button>
<script src="<?= asset('js/app.js') ?>" defer></script>
</body>
</html>
