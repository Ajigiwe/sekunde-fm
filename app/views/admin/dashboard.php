<?php
/** @var array $counts */ /** @var array $summary */ /** @var array $daily */
/** @var array $top */ /** @var array $drafts */ /** @var array|null $flash */
use App\Models\Post;
$max = max(1, max($daily ?: [1]));
?>
<?php if ($flash): ?><div class="alert alert--<?= $flash['type'] === 'error' ? 'error' : 'ok' ?>"><?= e($flash['msg']) ?></div><?php endif; ?>

<div class="page-head">
  <h1>Dashboard</h1>
  <a class="btn" href="<?= url('admin/posts/create') ?>">New story</a>
</div>

<div class="cards">
  <div class="card-stat">
    <span class="card-stat__label">Visits today</span>
    <strong><?= number_format($summary['today']) ?></strong>
    <span class="card-stat__meta"><?= number_format($summary['today_uniques']) ?> unique</span>
  </div>
  <div class="card-stat">
    <span class="card-stat__label">Last 7 days</span>
    <strong><?= number_format($summary['week']) ?></strong>
    <span class="card-stat__meta"><?= number_format($summary['month']) ?> in 30 days</span>
  </div>
  <div class="card-stat">
    <span class="card-stat__label">Published</span>
    <strong><?= number_format($counts['published']) ?></strong>
    <span class="card-stat__meta"><?= number_format($counts['draft']) ?> drafts · <?= number_format($counts['scheduled']) ?> scheduled</span>
  </div>
  <div class="card-stat">
    <span class="card-stat__label">All-time views</span>
    <strong><?= number_format($summary['total']) ?></strong>
    <span class="card-stat__meta"><?= number_format($summary['uniques']) ?> unique visitors</span>
  </div>
</div>

<?php if (can('manage_options')): ?>
  <?php
  $backupAge = $lastBackup ? (int) floor((time() - (int) $lastBackup['created']) / 86400) : null;
  $stale = $backupAge === null || $backupAge >= 7;
  ?>
  <div class="backup-strip<?= $stale ? ' backup-strip--warn' : '' ?>">
    <span>
      <?php if ($lastBackup === null): ?>
        <strong>No backup yet.</strong> If the database is lost, every story goes with it.
      <?php elseif ($stale): ?>
        <strong>Last backup was <?= $backupAge ?> day<?= $backupAge === 1 ? '' : 's' ?> ago.</strong> Worth taking a fresh one.
      <?php else: ?>
        Last backup: <?= e(date('j M Y, H:i', (int) $lastBackup['created'])) ?> (<?= e(\App\Models\Backup::human((int) $lastBackup['size'])) ?>).
      <?php endif; ?>
    </span>
    <a class="btn btn--ghost btn--sm" href="<?= url('admin/backups') ?>"><?= $stale ? 'Take a backup' : 'Manage backups' ?></a>
  </div>
<?php endif; ?>

<section class="panel">
  <div class="panel__head"><h2>Visits, last 14 days</h2><a href="<?= url('admin/traffic') ?>">Traffic detail</a></div>
  <div class="chart">
    <?php foreach ($daily as $day => $n): ?>
      <div class="chart__bar" title="<?= e($day) ?>: <?= (int) $n ?>">
        <span style="height: <?= max(2, (int) round($n / $max * 100)) ?>%"></span>
        <em><?= e(date('j', strtotime($day))) ?></em>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<div class="split">
  <section class="panel">
    <div class="panel__head"><h2>Most read</h2></div>
    <ol class="rank">
      <?php foreach ($top as $i => $p): ?>
      <li><span class="rank__n"><?= $i + 1 ?></span><a href="<?= url('admin/posts/edit/' . $p['id']) ?>"><?= e($p['title']) ?></a><em><?= number_format((int) $p['views']) ?></em></li>
      <?php endforeach; ?>
      <?php if (!$top): ?><li class="muted">No stories yet.</li><?php endif; ?>
    </ol>
  </section>

  <section class="panel">
    <div class="panel__head"><h2>Drafts</h2></div>
    <ul class="plainlist">
      <?php foreach ($drafts as $p): ?>
        <li><a href="<?= url('admin/posts/edit/' . $p['id']) ?>"><?= e($p['title']) ?></a><em><?= e(human_date($p['updated_at'], false)) ?></em></li>
      <?php endforeach; ?>
      <?php if (!$drafts): ?><li class="muted">Nothing in drafts.</li><?php endif; ?>
    </ul>
  </section>
</div>
