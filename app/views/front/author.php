<?php
/** @var array $author */
/** @var array $posts */
/** @var int $total */
use App\Models\Post;
?>
<div class="container">
  <header class="page-head page-head--author reveal">
    <div class="author-badge" aria-hidden="true"><?= e(mb_substr($author['name'], 0, 1)) ?></div>
    <div>
      <span class="eyebrow">Journalist</span>
      <h1><?= e($author['name']) ?></h1>
      <p class="page-head__meta"><?= (int) $total ?> stories<?= $author['bio'] ? ' · ' . e($author['bio']) : '' ?></p>
    </div>
  </header>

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
</div>
