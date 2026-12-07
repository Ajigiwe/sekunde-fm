<?php
/** @var array $state @var array $config @var array $history @var array $snapshots @var array|null $head @var bool $behind @var bool $tokenSet */
$short = static fn (string $sha): string => $sha !== '' ? substr($sha, 0, 8) : '—';
?>
<?php if ($flash): ?><div class="alert alert--<?= $flash['type'] === 'error' ? 'error' : 'ok' ?>"><?= e($flash['msg']) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert--error"><?= e($error) ?></div><?php endif; ?>

<div class="page-head">
  <h1>Deploy</h1>
  <p class="tiny muted">Pulls a commit from GitHub over HTTPS and writes it over the application. No shell, no cPanel.</p>
</div>

<div class="split">
  <section class="panel">
    <div class="panel__head"><h2>Live code</h2><span class="tiny muted"><?= e($config['repo']) ?> · <?= e($config['branch']) ?></span></div>
    <table class="table table--tight">
      <tr><th>Deployed commit</th><td><code><?= e($short((string) ($state['sha'] ?? ''))) ?></code>
        <?php if (!empty($state['deployed_at'])): ?><span class="tiny muted"> · <?= e(date('j M Y H:i', strtotime((string) $state['deployed_at']))) ?></span><?php endif; ?>
      </td></tr>
      <?php if (!empty($state['message'])): ?>
        <tr><th>Message</th><td class="tiny"><?= e(mb_strimwidth((string) $state['message'], 0, 160, '…')) ?></td></tr>
      <?php endif; ?>
      <?php if (!empty($state['snapshot'])): ?>
        <tr><th>Snapshot</th><td class="tiny"><code><?= e((string) $state['snapshot']) ?></code></td></tr>
      <?php endif; ?>
    </table>

    <div class="deploy-actions">
      <a class="btn btn--ghost" href="<?= url('admin/deploy') ?>?check=1">Check GitHub for updates</a>
    </div>

    <?php if ($head): ?>
      <div class="deploy-head">
        <div class="tiny muted">Latest on <?= e($config['branch']) ?></div>
        <div><code><?= e($short($head['sha'])) ?></code> · <?= e($head['author']) ?> · <?= e(date('j M Y H:i', strtotime((string) $head['date']))) ?></div>
        <p class="tiny"><?= e(mb_strimwidth((string) $head['message'], 0, 220, '…')) ?></p>
        <?php if ($behind): ?>
          <span class="chip chip--warn">update available</span>
        <?php else: ?>
          <span class="chip">up to date</span>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </section>

  <section class="panel">
    <div class="panel__head"><h2>Deploy</h2></div>
    <div class="restore-warn">
      <strong>Read this first.</strong> A deploy replaces <code>app/</code>, <code>public/</code>, <code>tools/</code> and
      <code>docs/</code> with the commit you choose. It never touches <code>app/config.php</code>,
      <code>public/uploads/</code> or <code>storage/</code>. A snapshot of the current code is taken first, and
      rollback restores it.
    </div>

    <form action="<?= url('admin/deploy/run') ?>" method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="expect_sha" value="<?= e((string) ($head['sha'] ?? '')) ?>">
      <label class="check"><input type="checkbox" name="confirm" value="1"> I understand this overwrites the running code.</label>
      <label class="check"><input type="checkbox" name="force" value="1"> Deploy even if the live copy is already at that commit</label>
      <button class="btn" type="submit" <?= $config['enabled'] ? '' : 'disabled' ?>>Deploy latest <?= e($config['branch']) ?></button>
      <?php if (!$config['enabled']): ?><p class="tiny warn-mark">Deploys are switched off below.</p><?php endif; ?>
    </form>

    <hr class="rule">
    <form action="<?= url('admin/deploy/rollback') ?>" method="post" onsubmit="return confirm('Roll the code back to the last snapshot?');">
      <?= csrf_field() ?>
      <label class="check"><input type="checkbox" name="confirm" value="1"> Restore the code snapshot taken before the last deploy</label>
      <button class="btn btn--danger" type="submit" <?= empty($state['snapshot']) ? 'disabled' : '' ?>>Roll back</button>
    </form>
  </section>
</div>

<section class="panel">
  <div class="panel__head"><h2>Repository</h2><span class="tiny muted">a private repo needs a token with read access</span></div>
  <form action="<?= url('admin/deploy/settings') ?>" method="post">
    <?= csrf_field() ?>
    <div class="field-row">
      <label class="field"><span>Repository</span><input type="text" name="repo" value="<?= e($config['repo']) ?>" placeholder="owner/name" required></label>
      <label class="field"><span>Branch</span><input type="text" name="branch" value="<?= e($config['branch']) ?>" placeholder="main"></label>
    </div>
    <label class="field">
      <span>Access token <em class="muted"><?= $tokenSet ? 'a token is saved; leave empty to keep it' : 'optional for a public repository' ?></em></span>
      <input type="password" name="token" placeholder="<?= $tokenSet ? '•••••••• saved' : 'ghp_…' ?>" autocomplete="off">
    </label>
    <label class="check"><input type="checkbox" name="enabled" value="1" <?= $config['enabled'] ? 'checked' : '' ?>> Allow deploys from this screen</label>
    <?php if ($tokenSet): ?>
      <label class="check"><input type="checkbox" name="clear_token" value="1"> Remove the saved token</label>
    <?php endif; ?>
    <button class="btn" type="submit">Save</button>
  </form>
</section>

<div class="split">
  <section class="panel">
    <div class="panel__head"><h2>Database schema</h2>
      <span class="tiny muted"><?= count($applied) ?> of <?= count($applied) + count($pending) ?> applied</span>
    </div>

    <?php if (!$pending): ?>
      <p class="tiny muted">Up to date — every file in <code>app/migrations/</code> has been applied.</p>
    <?php else: ?>
      <div class="restore-warn">
        A deploy ships code, not schema. These files have not run yet, so a new column or table
        may be missing. They run in filename order and a statement that is already applied is skipped.
      </div>
      <ul class="plainlist">
        <?php foreach ($pending as $file): ?>
          <li>
            <span class="mono tiny"><?= e($file) ?></span>
            <?php if (isset($failed[$file])): ?>
              <em class="tiny warn-mark">failed: <?= e($failed[$file]) ?></em>
            <?php else: ?>
              <em class="tiny">pending</em>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
      <form action="<?= url('admin/deploy/migrate') ?>" method="post" onsubmit="return confirm('Run these migrations against the live database?');">
        <?= csrf_field() ?>
        <button class="btn" type="submit">Run pending (<?= count($pending) ?>)</button>
      </form>
    <?php endif; ?>
  </section>

  <section class="panel">
    <div class="panel__head"><h2>Applied</h2></div>
    <?php if (!$applied): ?>
      <p class="tiny muted">None recorded yet.</p>
    <?php else: ?>
      <ul class="plainlist">
        <?php foreach ($applied as $name => $when): ?>
          <li><span class="mono tiny"><?= e($name) ?></span><em class="tiny"><?= e(date('j M Y H:i', strtotime((string) $when))) ?></em></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>

<section class="panel">
  <div class="panel__head"><h2>Host readiness</h2>
    <span class="tiny muted"><?= count(array_filter($env, static fn ($c) => $c['ok'])) ?> of <?= count($env) ?> checks pass</span>
  </div>
  <table class="table table--tight">
    <tbody>
    <?php foreach ($env as $check): ?>
      <tr>
        <td class="tiny" style="width:38%"><?= e($check['label']) ?></td>
        <td class="tiny" style="width:10%"><?= $check['ok'] ? '<span class="ok-mark">ok</span>' : '<span class="warn-mark">fail</span>' ?></td>
        <td class="tiny mono"><?= e($check['detail']) ?></td>
        <td class="tiny muted"><?php if (!$check['ok'] && $check['fix']): ?><?= e($check['fix']) ?><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>

<div class="split">
  <section class="panel">
    <div class="panel__head"><h2>History</h2></div>
    <?php if (!$history): ?>
      <p class="tiny muted">No deploys yet.</p>
    <?php else: ?>
      <table class="table table--tight">
        <thead><tr><th>When</th><th>Commit</th><th>By</th><th class="num">Files</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($history as $row): ?>
          <tr>
            <td class="tiny"><?= e(date('j M H:i', strtotime((string) $row['created_at']))) ?></td>
            <td class="tiny mono"><code><?= e($short((string) $row['sha'])) ?></code></td>
            <td class="tiny"><?= e((string) ($row['actor'] ?? '—')) ?></td>
            <td class="num tiny"><?= (int) $row['files'] ?></td>
            <td class="tiny"><?= e((string) $row['status']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </section>

  <section class="panel">
    <div class="panel__head"><h2>Snapshots</h2><span class="tiny muted">newest 6 kept</span></div>
    <?php if (!$snapshots): ?>
      <p class="tiny muted">None yet — the first deploy creates one.</p>
    <?php else: ?>
      <ul class="plainlist">
        <?php foreach ($snapshots as $s): ?>
          <li><span class="mono tiny"><?= e($s['name']) ?></span>
            <em class="tiny"><?= number_format($s['size'] / 1024) ?> KB · <?= e(date('j M H:i', $s['when'])) ?></em></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>
