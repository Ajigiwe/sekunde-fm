<?php
/** @var string $stream */
/** @var array $latest */
use App\Models\Post;
?>
<div class="container">
  <section class="listen-page">
    <div class="listen-page__intro">
      <span class="eyebrow">On air</span>
      <h1>Listen to Sekunde FM</h1>
      <p class="listen-page__tag">Adze Papa Aba Fie — news, music and conversation from Ghana's Western Region.</p>

      <?php if ($stream !== ''): ?>
        <div class="player">
          <audio class="player__audio" controls preload="none" src="<?= e($stream) ?>">
            Your browser does not support audio playback.
          </audio>
          <p class="player__hint">Live stream &middot; <a href="<?= e($stream) ?>" target="_blank" rel="noopener">open in a player</a></p>
        </div>
      <?php else: ?>
        <div class="player player--empty">
          <p><strong>The stream address is not configured yet.</strong></p>
          <p class="player__hint">Add it in <code>settings.stream_url</code> (Icecast/Shoutcast URL or an embed) and the player appears here automatically.</p>
        </div>
      <?php endif; ?>
    </div>

    <div class="listen-page__side">
      <div class="section-head section-head--tight"><h2>Latest from the newsroom</h2></div>
      <ul class="latest__mini">
        <?php foreach ($latest as $post): ?>
        <li>
          <a href="<?= e(Post::permalink($post)) ?>"><?= e($post['title']) ?></a>
          <div class="meta"><?= e(time_ago($post['published_at'])) ?></div>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </section>
</div>
