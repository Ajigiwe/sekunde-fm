<?php
/** @var array $backups @var string $dir @var bool $writable @var bool $zip @var int $free @var string $limit */
$total = 0;
foreach ($backups as $b) {
    $total += $b['size'];
}
?>
<?php if ($flash): ?><div class="alert alert--<?= $flash['type'] === 'error' ? 'error' : 'ok' ?>"><?= e($flash['msg']) ?></div><?php endif; ?>

<div class="page-head">
  <h1>Backups</h1>
  <p class="tiny muted">Stored in <code>storage/backups/</code>, outside the public folder — nobody can download these from the web without signing in.</p>
</div>

<?php if (!$zip): ?>
  <div class="alert alert--error">The PHP <code>zip</code> extension is not available on this server, so backups cannot be created.</div>
<?php elseif (!$writable): ?>
  <div class="alert alert--error"><code>storage/backups/</code> is not writable. Set its permissions to 775 and reload this page.</div>
<?php endif; ?>

<section class="panel">
  <div class="panel__head">
    <h2>Take a backup</h2>
    <span class="tiny muted"><?= count($backups) ?> saved · <?= \App\Models\Backup::human($total) ?> · <?= \App\Models\Backup::human($free) ?> free on disk</span>
  </div>

  <form action="<?= url('admin/backups/create') ?>" method="post" class="backup-form">
    <?= csrf_field() ?>
    <label class="check">
      <input type="checkbox" name="with_images" value="1">
      <span>Include uploaded images <em class="muted">— bigger file, but a restore then brings the photos back too</em></span>
    </label>
    <button class="btn" type="submit" <?= $zip && $writable ? '' : 'disabled' ?>>Create backup now</button>
  </form>

  <p class="tiny muted backup-note">
    A backup holds every story, page, section, user, setting and traffic record, plus an <code>restore.sql</code> you can also import in phpMyAdmin. They are kept outside the site so a mistake in the admin cannot delete them along with the database.
  </p>
</section>

<section class="panel">
  <div class="panel__head"><h2>Saved backups</h2></div>

  <?php if (!$backups): ?>
    <p class="muted tiny">No backups yet. Press <strong>Create backup now</strong> — it takes about a second.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr><th>File</th><th>Created</th><th class="num">Size</th><th>Contents</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($backups as $b): ?>
          <tr>
            <td><code><?= e($b['file']) ?></code></td>
            <td><?= e(date('j M Y, H:i', $b['created'])) ?><span class="tiny muted"> · <?= e(time_ago(gmdate('Y-m-d H:i:s', $b['created']))) ?></span></td>
            <td class="num"><?= e(\App\Models\Backup::human($b['size'])) ?></td>
            <td class="tiny"><?= $b['images'] ? 'Database + images' : 'Database only' ?></td>
            <td class="row-actions">
              <a class="btn btn--ghost btn--sm" href="<?= url('admin/backups/download/' . rawurlencode($b['file'])) ?>">Download</a>
              <button class="btn btn--ghost btn--sm" type="button"
                      data-restore="<?= e($b['file']) ?>"
                      data-when="<?= e(date('j M Y, H:i', $b['created'])) ?>">Restore</button>
              <form action="<?= url('admin/backups/delete/' . rawurlencode($b['file'])) ?>" method="post" class="inline"
                    onsubmit="return confirm('Delete <?= e($b['file']) ?>? This cannot be undone.');">
                <?= csrf_field() ?>
                <button class="btn btn--danger btn--sm" type="submit">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<section class="panel">
  <div class="panel__head"><h2>Restore</h2><span class="tiny muted">replaces the whole database</span></div>

  <div class="restore-warn">
    <strong>Read this first.</strong> Restoring replaces every story, section, user and setting with the contents of the backup.
    Anything published since that backup is lost. A safety copy of the current database is taken automatically before the restore runs,
    so a mistake can itself be undone — but only from this screen.
    <?php if (!$backups): ?><br><span class="muted">Pick a saved backup above, or upload one below.</span><?php endif; ?>
  </div>

  <form action="<?= url('admin/backups/restore') ?>" method="post" enctype="multipart/form-data" id="restoreForm">
    <?= csrf_field() ?>
    <input type="hidden" name="file" id="restoreFile" value="">

    <div class="restore-target" id="restoreTarget" hidden>
      Restoring <code id="restoreName">—</code> <button type="button" class="btn btn--ghost btn--sm" id="restoreClear">Clear</button>
    </div>

    <label class="field">
      <span>Or upload a backup from your computer <em class="muted">(.zip, up to <?= e($limit) ?>)</em></span>
      <input type="file" name="archive" accept=".zip,application/zip">
    </label>

    <label class="check">
      <input type="checkbox" name="confirm" value="1" id="restoreConfirm">
      <span>I understand this replaces everything currently on the site.</span>
    </label>

    <button class="btn btn--danger" type="submit" id="restoreGo" disabled>Restore now</button>
  </form>
</section>

<script nonce="<?= csp_nonce() ?>">
(function () {
  var file = document.getElementById('restoreFile');
  var name = document.getElementById('restoreName');
  var target = document.getElementById('restoreTarget');
  var confirmBox = document.getElementById('restoreConfirm');
  var go = document.getElementById('restoreGo');
  var upload = document.querySelector('#restoreForm input[type=file]');

  function sync() {
    var picked = file.value !== '' || (upload.files && upload.files.length > 0);
    go.disabled = !(picked && confirmBox.checked);
  }

  document.querySelectorAll('[data-restore]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      file.value = btn.getAttribute('data-restore');
      name.textContent = btn.getAttribute('data-restore') + ' (' + btn.getAttribute('data-when') + ')';
      target.hidden = false;
      upload.value = '';
      document.getElementById('restoreForm').scrollIntoView({ behavior: 'smooth', block: 'center' });
      sync();
    });
  });

  document.getElementById('restoreClear').addEventListener('click', function () {
    file.value = '';
    target.hidden = true;
    sync();
  });

  confirmBox.addEventListener('change', sync);
  upload.addEventListener('change', function () { file.value = ''; target.hidden = true; sync(); });
  sync();
})();
</script>
