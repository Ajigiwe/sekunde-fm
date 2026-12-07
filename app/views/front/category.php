<?php
/** @var array $category */
/** @var array $posts */
/** @var array|null $lead */
/** @var array $rest */
/** @var array $mostRead */
/** @var int $total */
use App\Models\Post;
?>
<div class="container">
  <header class="page-head reveal">
    <span class="eyebrow">Section</span>
    <h1><?= e($category['name']) ?></h1>
    <p class="page-head__meta"><?= (int) $total ?> stories<?= $category['description'] ? ' · ' . e($category['description']) : '' ?></p>
  </header>

  <div class="layout">
    <section>
      <?php if ($lead): $lp = $lead; ?>
      <article class="card card--lead card--section reveal">
        <a class="card__media" href="<?= e(Post::permalink($lp)) ?>">
          <img src="<?= e(media_url($lp['image'])) ?>" alt="<?= e($lp['title']) ?>" width="720" height="405" fetchpriority="high">
        </a>
        <div class="card__body">
          <h2 class="card__title card__title--xl"><a href="<?= e(Post::permalink($lp)) ?>"><?= e($lp['title']) ?></a></h2>
          <p class="card__dek"><?= e(excerpt_of($lp['dek'] ?? $lp['body'], 200)) ?></p>
          <div class="meta"><?= e(human_date($lp['published_at'])) ?> &middot; <?= reading_time($lp['body']) ?> min read</div>
        </div>
      </article>
      <?php endif; ?>

      <div class="grid-3">
        <?php foreach ($rest as $post): ?>
        <article class="card card--grid reveal">
          <a class="card__media" href="<?= e(Post::permalink($post)) ?>">
            <img src="<?= e(media_url($post['image'])) ?>" alt="<?= e($post['title']) ?>" loading="lazy" width="360" height="203">
          </a>
          <div class="card__body">
            <h3 class="card__title"><a href="<?= e(Post::permalink($post)) ?>"><?= e($post['title']) ?></a></h3>
            <p class="card__dek"><?= e(excerpt_of($post['dek'] ?? $post['body'], 100)) ?></p>
            <div class="meta"><?= e(time_ago($post['published_at'])) ?></div>
          </div>
        </article>
        <?php endforeach; ?>
      </div>

      <?php if (!$posts): ?>
        <p class="empty">No stories in this section yet.</p>
      <?php endif; ?>

      <?php view_partial('pagination', ['page' => $page, 'pages' => $pages, 'basePath' => $basePath]); ?>
    </section>

    <aside class="rail">
      <section class="rail__block">
        <div class="section-head section-head--tight"><h2>Most read</h2></div>
        <ol class="rank">
          <?php foreach ($mostRead as $n => $item): ?>
          <li><span class="rank__n"><?= $n + 1 ?></span><a href="<?= e(Post::permalink($item)) ?>"><?= e($item['title']) ?></a></li>
          <?php endforeach; ?>
        </ol>
      </section>
    </aside>
  </div>
</div>
