<?php
/** @var array $page */
/** @var array $latest */
use App\Models\Post;
?>
<div class="container">
  <div class="article-layout">
    <article class="article-col">
      <header class="page-head page-head--inline reveal">
        <span class="eyebrow">Sekunde FM</span>
        <h1 class="article__title"><?= e($page['title']) ?></h1>
      </header>
      <div class="article-body static-page">
        <?= $page['body'] ?>
      </div>
    </article>

    <aside class="article-side">
      <section class="rail__block">
        <div class="section-head section-head--tight"><h2>Latest</h2></div>
        <ul class="latest__mini">
          <?php foreach ($latest as $post): ?>
          <li>
            <a href="<?= e(Post::permalink($post)) ?>"><?= e($post['title']) ?></a>
            <div class="meta"><?= e(time_ago($post['published_at'])) ?></div>
          </li>
          <?php endforeach; ?>
        </ul>
      </section>
      <section class="rail__block">
        <div class="section-head section-head--tight"><h2>Listen live</h2></div>
        <p><a class="btn btn--sm btn--red" href="<?= url('listen/') ?>">Listen Live</a></p>
      </section>
    </aside>
  </div>
</div>
