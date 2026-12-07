<?php
/** @var array $post */
/** @var array $related */
/** @var array $mostRead */
use App\Models\Post;

$shareUrl = rawurlencode(Post::permalink($post));
?>
<div class="container">
  <div class="article-layout">
    <article class="article-col">
      <a class="eyebrow" href="<?= url('category/' . $post['category_slug'] . '/') ?>"><?= e($post['category_name']) ?></a>
      <h1 class="article__title"><?= e($post['title']) ?></h1>
      <?php if (!empty($post['dek'])): ?>
        <p class="article__dek"><?= e($post['dek']) ?></p>
      <?php endif; ?>
      <div class="article__meta">
        <span>By <?= e($post['author_name'] ?? 'Sekunde FM') ?></span>
        <span><?= e(human_date($post['published_at'])) ?></span>
        <span><?= reading_time($post['body']) ?> min read</span>
      </div>

      <?php if (!empty($post['image'])): ?>
      <figure class="article__figure">
        <img src="<?= e(media_url($post['image'])) ?>" alt="<?= e($post['title']) ?>" width="1140" height="640" fetchpriority="high">
        <?php if (!empty($post['image_credit'])): ?>
          <figcaption><?= e($post['image_credit']) ?></figcaption>
        <?php endif; ?>
      </figure>
      <?php endif; ?>

      <div class="article-body">
        <?= sanitize_story_html((string) $post['body']) ?>
      </div>

      <div class="share">
        <span class="share__label">Share</span>
        <a href="https://wa.me/?text=<?= $shareUrl ?>" rel="nofollow noopener" target="_blank">WhatsApp</a>
        <a href="https://www.facebook.com/sharer/sharer.php?u=<?= $shareUrl ?>" rel="nofollow noopener" target="_blank">Facebook</a>
        <a href="https://twitter.com/intent/tweet?url=<?= $shareUrl ?>" rel="nofollow noopener" target="_blank">X</a>
        <a href="mailto:?subject=<?= rawurlencode($post['title']) ?>&body=<?= $shareUrl ?>">Email</a>
      </div>

      <div class="author-box">
        <div class="author-box__avatar" aria-hidden="true"><?= e(mb_substr($post['author_name'] ?? 'S', 0, 1)) ?></div>
        <div>
          <h3><?= e($post['author_name'] ?? 'Sekunde FM') ?></h3>
          <p>Reporting for Sekunde FM — news, politics and community stories from the Western Region and beyond.</p>
        </div>
      </div>

      <?php if ($related): ?>
      <section class="related">
        <div class="section-head"><h2>Related stories</h2></div>
        <div class="grid-4">
          <?php foreach ($related as $item): ?>
          <article class="card card--grid">
            <a class="card__media" href="<?= e(Post::permalink($item)) ?>">
              <img src="<?= e(media_url($item['image'])) ?>" alt="<?= e($item['title']) ?>" loading="lazy" width="280" height="158">
            </a>
            <div class="card__body">
              <h3 class="card__title"><a href="<?= e(Post::permalink($item)) ?>"><?= e($item['title']) ?></a></h3>
              <div class="meta"><?= e(human_date($item['published_at'])) ?></div>
            </div>
          </article>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>
    </article>

    <aside class="article-side">
      <section class="rail__block">
        <div class="section-head section-head--tight"><h2>Most read</h2></div>
        <ol class="rank">
          <?php foreach ($mostRead as $n => $item): ?>
          <li>
            <span class="rank__n"><?= $n + 1 ?></span>
            <a href="<?= e(Post::permalink($item)) ?>"><?= e($item['title']) ?></a>
          </li>
          <?php endforeach; ?>
        </ol>
      </section>

      <section class="rail__block">
        <div class="section-head section-head--tight"><h2>Listen live</h2></div>
        <p class="rail__note">Sekunde FM on air now.</p>
        <p><a class="btn btn--sm btn--red" href="<?= url('listen/') ?>">Listen Live</a></p>
      </section>
    </aside>
  </div>
</div>
