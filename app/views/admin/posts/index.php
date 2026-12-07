<?php
/** @var array $list */ /** @var string $q */ /** @var string $status */ /** @var array $counts */
use App\Models\Post;
?>
<?php if ($flash): ?><div class="alert alert--<?= $flash['type'] === 'error' ? 'error' : 'ok' ?>"><?= e($flash['msg']) ?></div><?php endif; ?>

<div class="page-head">
  <h1>Stories <span class="muted"><?= number_format($list['total']) ?></span></h1>
  <a class="btn" href="<?= url('admin/posts/create') ?>">New story</a>
</div>

<form class="filters" method="get" action="<?= url('admin/posts') ?>">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search headlines…">
  <select name="status">
    <option value="">All statuses</option>
    <?php foreach (['published' => 'Published', 'draft' => 'Draft', 'scheduled' => 'Scheduled'] as $k => $label): ?>
      <option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $label ?> (<?= (int) ($counts[$k] ?? 0) ?>)</option>
    <?php endforeach; ?>
  </select>
  <button class="btn btn--ghost" type="submit">Filter</button>
</form>

<div class="table-wrap">
<table class="table">
  <thead>
    <tr><th>Headline</th><th>Section</th><th>Status</th><th>Published</th><th class="num">Views</th><th></th></tr>
  </thead>
  <tbody>
    <?php foreach ($list['items'] as $p): ?>
    <tr>
      <td>
        <a class="strong" href="<?= url('admin/posts/edit/' . $p['id']) ?>"><?= e($p['title']) ?></a>
        <div class="tiny"><?= e($p['slug']) ?></div>
      </td>
      <td><?= e($p['category_name'] ?? '—') ?></td>
      <td><span class="pill pill--<?= e($p['status']) ?>"><?= e($p['status']) ?></span><?= $p['is_breaking'] ? ' <span class="pill pill--breaking">breaking</span>' : '' ?></td>
      <td class="tiny"><?= e(human_date($p['published_at'])) ?></td>
      <td class="num"><?= number_format((int) $p['views']) ?></td>
      <td class="row-actions">
        <a href="<?= e(Post::permalink($p)) ?>" target="_blank" rel="noopener">View</a>
        <form action="<?= url('admin/posts/delete/' . $p['id']) ?>" method="post" onsubmit="return confirm('Delete this story permanently?');">
          <?= csrf_field() ?>
          <button type="submit" class="linkbtn linkbtn--danger">Delete</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$list['items']): ?>
      <tr><td colspan="6" class="muted">No stories match that filter.</td></tr>
    <?php endif; ?>
  </tbody>
</table>
</div>

<?php if ($list['pages'] > 1): ?>
<nav class="pager">
  <?php for ($p = 1; $p <= $list['pages']; $p++): ?>
    <?php if ($p === $list['page']): ?>
      <span class="pager__current"><?= $p ?></span>
    <?php else: ?>
      <a href="<?= url('admin/posts') ?>?q=<?= rawurlencode($q) ?>&status=<?= rawurlencode($status) ?>&page=<?= $p ?>"><?= $p ?></a>
    <?php endif; ?>
  <?php endfor; ?>
</nav>
<?php endif; ?>
