<?php
/** @var string $q */
/** @var array $posts */
/** @var int $total */
use App\Models\Post;
?>
<div class="container">
  <header class="page-head reveal">
    <span class="eyebrow">Search</span>
    <h1><?= $q !== '' ? 'Results for “' . e($q) . '”' : 'Search Sekunde FM' ?></h1>
    <form class="search-form" action="<?= url('search/') ?>" method="get" role="search">
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search news, politics, business…" aria-label="Search">
      <button type="submit">Search</button>
    </form>
    <?php if ($q !== ''): ?>
      <p class="page-head__meta"><?= (int) $total ?> <?= $total === 1 ? 'story' : 'stories' ?> found</p>
    <?php endif; ?>
  </header>

  <?php if ($posts): ?>
  <div class="grid-3">
    <?php foreach ($posts as $post): ?>
    <article class="card card--grid reveal">
      <a class="card__media" href="<?= e(Post::permalink($post)) ?>">
        <img src="<?= e(media_url($post['image'])) ?>" alt="<?= e($post['title']) ?>" loading="lazy" width="360" height="203">
      </a>
      <div class="card__body">
        <a class="eyebrow" href="<?= url('category/' . $post['category_slug'] . '/') ?>"><?= e($post['category_name']) ?></a>
        <h2 class="card__title"><a href="<?= e(Post::permalink($post)) ?>"><?= e($post['title']) ?></a></h2>
        <div class="meta"><?= e(human_date($post['published_at'])) ?></div>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
  <?php view_partial('pagination', ['page' => $page, 'pages' => $pages, 'basePath' => $basePath]); ?>
  <?php elseif ($q !== ''): ?>
    <p class="empty">Nothing matched “<?= e($q) ?>”. Try a different word or browse a section above.</p>
  <?php endif; ?>
</div>
