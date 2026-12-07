<?php /** @var array $items */ ?>
<?php if ($flash): ?><div class="alert alert--<?= $flash['type'] === 'error' ? 'error' : 'ok' ?>"><?= e($flash['msg']) ?></div><?php endif; ?>

<div class="page-head"><h1>Media</h1></div>

<section class="panel">
  <div class="panel__head"><h2>Upload</h2><span class="tiny">JPEG/PNG/WebP/GIF, up to 12 MB — converted to WebP at 1600/800/400 px</span></div>
  <form action="<?= url('admin/media/upload') ?>" method="post" enctype="multipart/form-data" class="upload">
    <?= csrf_field() ?>
    <input type="file" name="image" accept="image/*" required>
    <input type="text" name="alt" placeholder="Alt text (describe the photo)">
    <button class="btn" type="submit">Upload</button>
  </form>
</section>

<section class="panel">
  <div class="panel__head"><h2>Library</h2><span class="tiny"><?= count($items) ?> recent</span></div>
  <?php if (!$items): ?>
    <p class="muted">Nothing uploaded through the admin yet. The 247 images migrated from WordPress live in <code>public/uploads</code> and are already usable — paste a path into a story’s lead image field, or upload new ones here.</p>
  <?php else: ?>
  <div class="media-grid">
    <?php foreach ($items as $m): ?>
      <figure class="media-grid__item">
        <img src="<?= e(media_url($m['path'])) ?>" alt="<?= e($m['alt'] ?? '') ?>" loading="lazy">
        <figcaption>
          <input type="text" value="<?= e($m['path']) ?>" readonly onclick="this.select()">
          <span class="tiny"><?= number_format((int) $m['bytes'] / 1024) ?> KB</span>
        </figcaption>
      </figure>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>
