<?php
/** @var int $page */ /** @var int $pages */ /** @var string $basePath */
if ($pages <= 1) {
    return;
}
$window = 2;
$from = max(1, $page - $window);
$to = min($pages, $page + $window);
$href = static fn (int $p): string => url($basePath . ($p > 1 ? 'page/' . $p . '/' : ''));
?>
<nav class="pager" aria-label="Pagination">
  <?php if ($page > 1): ?>
    <a class="pager__step" href="<?= e($href($page - 1)) ?>" rel="prev">&larr; Newer</a>
  <?php else: ?>
    <span class="pager__step is-disabled">&larr; Newer</span>
  <?php endif; ?>

  <span class="pager__pages">
    <?php if ($from > 1): ?>
      <a href="<?= e($href(1)) ?>">1</a>
      <?php if ($from > 2): ?><span class="pager__dots">…</span><?php endif; ?>
    <?php endif; ?>

    <?php for ($p = $from; $p <= $to; $p++): ?>
      <?php if ($p === $page): ?>
        <span class="pager__current" aria-current="page"><?= $p ?></span>
      <?php else: ?>
        <a href="<?= e($href($p)) ?>"><?= $p ?></a>
      <?php endif; ?>
    <?php endfor; ?>

    <?php if ($to < $pages): ?>
      <?php if ($to < $pages - 1): ?><span class="pager__dots">…</span><?php endif; ?>
      <a href="<?= e($href($pages)) ?>"><?= $pages ?></a>
    <?php endif; ?>
  </span>

  <?php if ($page < $pages): ?>
    <a class="pager__step" href="<?= e($href($page + 1)) ?>" rel="next">Older &rarr;</a>
  <?php else: ?>
    <span class="pager__step is-disabled">Older &rarr;</span>
  <?php endif; ?>
</nav>
