<?php
/** @var array $summary */ /** @var array $daily */ /** @var array $topPages */
/** @var array $referrers */ /** @var array $devices */ /** @var array $recent */ /** @var int $days */
$max = max(1, max($daily ?: [1]));
$deviceTotal = max(1, array_sum(array_column($devices, 'n')));
?>
<?php if ($flash): ?><div class="alert alert--<?= $flash['type'] === 'error' ? 'error' : 'ok' ?>"><?= e($flash['msg']) ?></div><?php endif; ?>

<div class="page-head">
  <h1>Traffic</h1>
  <div class="page-head__actions">
    <?php foreach ([1 => 'Today', 7 => '7 days', 30 => '30 days', 90 => '90 days'] as $d => $label): ?>
      <a class="chip <?= $days === $d ? 'is-active' : '' ?>" href="<?= url('admin/traffic') ?>?days=<?= $d ?>"><?= $label ?></a>
    <?php endforeach; ?>
  </div>
</div>

<div class="cards">
  <div class="card-stat"><span class="card-stat__label">Page views today</span><strong><?= number_format($summary['today']) ?></strong><span class="card-stat__meta"><?= number_format($summary['yesterday']) ?> yesterday</span></div>
  <div class="card-stat"><span class="card-stat__label">Unique visitors today</span><strong><?= number_format($summary['today_uniques']) ?></strong><span class="card-stat__meta"><?= number_format($summary['uniques']) ?> all time</span></div>
  <div class="card-stat"><span class="card-stat__label">Last 7 days</span><strong><?= number_format($summary['week']) ?></strong><span class="card-stat__meta"><?= number_format($summary['month']) ?> in 30 days</span></div>
  <div class="card-stat"><span class="card-stat__label">All page views</span><strong><?= number_format($summary['total']) ?></strong><span class="card-stat__meta">since <?= e(db()->query('SELECT MIN(visited_at) FROM visits')->fetchColumn() ?: 'today') ?></span></div>
</div>

<section class="panel">
  <div class="panel__head"><h2>Visits per day</h2><span class="tiny">last <?= count($daily) ?> days</span></div>
  <div class="chart">
    <?php foreach ($daily as $day => $n): ?>
      <div class="chart__bar" title="<?= e($day) ?>: <?= (int) $n ?> views">
        <span style="height: <?= max(2, (int) round($n / $max * 100)) ?>%"></span>
        <em><?= e(date('j', strtotime($day))) ?></em>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<div class="split">
  <section class="panel">
    <div class="panel__head"><h2>Top pages</h2><span class="tiny">last <?= (int) $days ?> days</span></div>
    <table class="table table--tight">
      <thead><tr><th>Page</th><th class="num">Views</th><th class="num">Unique</th></tr></thead>
      <tbody>
      <?php foreach ($topPages as $row): ?>
        <tr>
          <td>
            <span class="strong"><?= e($row['title'] ?: $row['path']) ?></span>
            <div class="tiny"><?= e($row['path']) ?></div>
          </td>
          <td class="num"><?= number_format((int) $row['n']) ?></td>
          <td class="num"><?= number_format((int) $row['uniques']) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$topPages): ?><tr><td colspan="3" class="muted">No visits recorded in this window yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </section>

  <section class="panel">
    <div class="panel__head"><h2>Devices</h2></div>
    <?php foreach ($devices as $d): ?>
      <div class="barrow">
        <span class="barrow__label"><?= e(ucfirst($d['device'])) ?></span>
        <span class="barrow__track"><span style="width: <?= round((int) $d['n'] / $deviceTotal * 100) ?>%"></span></span>
        <span class="barrow__n"><?= number_format((int) $d['n']) ?></span>
      </div>
    <?php endforeach; ?>
    <?php if (!$devices): ?><p class="muted">Nothing yet.</p><?php endif; ?>

    <div class="panel__head" style="margin-top:22px"><h2>Referrers</h2></div>
    <ul class="plainlist">
      <?php foreach ($referrers as $r): ?>
        <li><span><?= e($r['referrer']) ?></span><em><?= number_format((int) $r['n']) ?></em></li>
      <?php endforeach; ?>
      <?php if (!$referrers): ?><li class="muted">All traffic is direct so far.</li><?php endif; ?>
    </ul>
  </section>
</div>

<section class="panel">
  <div class="panel__head"><h2>Live log</h2><span class="tiny">latest 25 hits — IPs are stored as salted hashes only</span></div>
  <div class="table-wrap">
    <table class="table table--tight">
      <thead><tr><th>Time (GMT)</th><th>Path</th><th>Story</th><th>Device</th><th>Referrer</th><th>Visitor hash</th></tr></thead>
      <tbody>
      <?php foreach ($recent as $v): ?>
        <tr>
          <td class="tiny mono"><?= e($v['visited_at']) ?></td>
          <td class="tiny mono"><?= e($v['path']) ?></td>
          <td class="tiny"><?= e($v['title'] ?? '—') ?></td>
          <td class="tiny"><?= e($v['device']) ?></td>
          <td class="tiny"><?= e($v['referrer'] ?? 'direct') ?></td>
          <td class="tiny mono"><?= e($v['ip_hash']) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$recent): ?><tr><td colspan="6" class="muted">No hits logged yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
