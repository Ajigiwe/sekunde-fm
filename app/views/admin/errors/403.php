<?php /** @var string $capability */ /** @var string $role */ ?>
<div class="alert alert--error">
  Your role (<strong><?= e($role) ?></strong>) does not have access to this area.
</div>
<div class="panel">
  <h2 style="font-size:15px;margin-bottom:8px">Not allowed</h2>
  <p class="muted" style="margin:0 0 14px">
    This screen requires the <code><?= e($capability) ?></code> capability, which only an administrator has.
    Ask an admin if you need this changed.
  </p>
  <a class="btn btn--ghost" href="<?= url('admin/') ?>">Back to dashboard</a>
</div>
