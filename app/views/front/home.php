<?php
/** @var array|null $lead */
/** @var array $secondary */
/** @var array $rest */
/** @var array $strips */
/** @var array $mostRead */
use App\Models\Post;
?>
<div class="container">
  <?php if ($lead): ?>
  <section class="hero">
    <article class="card card--lead">
      <a class="card__media" href="<?= e(Post::permalink($lead)) ?>">
        <img src="<?= e(media_url($lead['image'])) ?>" alt="<?= e($lead['title']) ?>" width="720" height="405" fetchpriority="high">
      </a>
      <div class="card__body">
        <a class="eyebrow" href="<?= url('category/' . $lead['category_slug'] . '/') ?>"><?= e($lead['category_name']) ?></a>
        <h1 class="card__title card__title--xl"><a href="<?= e(Post::permalink($lead)) ?>"><?= e($lead['title']) ?></a></h1>
        <p class="card__dek"><?= e(excerpt_of($lead['dek'] ?? $lead['body'], 190)) ?></p>
        <div class="meta"><?= e(time_ago($lead['published_at'])) ?> &middot; <?= reading_time($lead['body']) ?> min read</div>
      </div>
    </article>

    <div class="hero__side">
      <?php foreach ($secondary as $post): ?>
      <article class="card card--sm">
        <a class="card__media" href="<?= e(Post::permalink($post)) ?>">
          <img src="<?= e(media_url($post['image'])) ?>" alt="<?= e($post['title']) ?>" loading="lazy" width="380" height="214">
        </a>
        <div class="card__body">
          <a class="eyebrow" href="<?= url('category/' . $post['category_slug'] . '/') ?>"><?= e($post['category_name']) ?></a>
          <h2 class="card__title"><a href="<?= e(Post::permalink($post)) ?>"><?= e($post['title']) ?></a></h2>
          <div class="meta"><?= e(time_ago($post['published_at'])) ?></div>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <div class="layout">
    <section class="latest">
      <div class="section-head">
        <h2>Latest news</h2>
        <a class="section-head__more" href="<?= url('category/news/') ?>">All news</a>
      </div>
      <ul class="latest__list">
        <?php $i = 0; foreach ($rest as $post): $i++; ?>
        <li>
          <article class="row">
            <a class="row__thumb" href="<?= e(Post::permalink($post)) ?>">
              <img src="<?= e(media_url($post['image'])) ?>" alt="<?= e($post['title']) ?>" loading="lazy" width="200" height="120">
            </a>
            <div class="row__body">
              <a class="eyebrow" href="<?= url('category/' . $post['category_slug'] . '/') ?>"><?= e($post['category_name']) ?></a>
              <h3 class="row__title"><a href="<?= e(Post::permalink($post)) ?>"><?= e($post['title']) ?></a></h3>
              <p class="row__dek"><?= e(excerpt_of($post['dek'] ?? $post['body'], 115)) ?></p>
              <div class="meta"><?= e(time_ago($post['published_at'])) ?></div>
            </div>
          </article>
        </li>
        <?php endforeach; ?>
      </ul>
    </section>

    <aside class="rail">
      <section class="rail__block">
        <div class="section-head section-head--tight">
          <h2>Most read</h2>
        </div>
        <ol class="rank">
          <?php foreach ($mostRead as $n => $post): ?>
          <li>
            <span class="rank__n"><?= $n + 1 ?></span>
            <a href="<?= e(Post::permalink($post)) ?>"><?= e($post['title']) ?></a>
          </li>
          <?php endforeach; ?>
        </ol>
      </section>

      <section class="rail__block">
        <div class="section-head section-head--tight">
          <h2>Follow us</h2>
        </div>
        <p class="rail__note">Get Sekunde FM headlines as they publish.</p>
        <p><a class="btn btn--sm" href="<?= url('page/contact/') ?>">Send us a story</a></p>
      </section>
    </aside>
  </div>

  <?php foreach ($strips as $strip): ?>
  <section class="strip">
    <div class="section-head">
      <h2><a href="<?= url('category/' . $strip['category']['slug'] . '/') ?>"><?= e($strip['category']['name']) ?></a></h2>
      <a class="section-head__more" href="<?= url('category/' . $strip['category']['slug'] . '/') ?>">View all</a>
    </div>
    <div class="strip__grid">
      <?php if ($strip['lead']): $lp = $strip['lead']; ?>
      <article class="card card--strip">
        <a class="card__media" href="<?= e(Post::permalink($lp)) ?>">
          <img src="<?= e(media_url($lp['image'])) ?>" alt="<?= e($lp['title']) ?>" loading="lazy" width="560" height="315">
        </a>
        <div class="card__body">
          <h3 class="card__title"><a href="<?= e(Post::permalink($lp)) ?>"><?= e($lp['title']) ?></a></h3>
          <p class="card__dek"><?= e(excerpt_of($lp['dek'] ?? $lp['body'], 130)) ?></p>
          <div class="meta"><?= e(human_date($lp['published_at'])) ?></div>
        </div>
      </article>
      <?php endif; ?>

      <ul class="strip__list">
        <?php foreach ($strip['items'] as $post): ?>
        <li>
          <article class="mini">
            <a class="mini__thumb" href="<?= e(Post::permalink($post)) ?>">
              <img src="<?= e(media_url($post['image'])) ?>" alt="<?= e($post['title']) ?>" loading="lazy" width="120" height="72">
            </a>
            <div>
              <h4 class="mini__title"><a href="<?= e(Post::permalink($post)) ?>"><?= e($post['title']) ?></a></h4>
              <div class="meta"><?= e(time_ago($post['published_at'])) ?></div>
            </div>
          </article>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </section>
  <?php endforeach; ?>
</div>
