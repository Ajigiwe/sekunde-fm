<?php
/** @var array $items */ /** @var int $me */
?>
<?php if ($flash): ?><div class="alert alert--<?= $flash['type'] === 'error' ? 'error' : 'ok' ?>"><?= e($flash['msg']) ?></div><?php endif; ?>

<div class="page-head"><h1>Team</h1></div>

<section class="panel">
  <div class="panel__head">
    <h2>Accounts</h2>
    <span class="tiny">admin = everything · editor = write, publish, edit anyone's story, sections, media</span>
  </div>
  <div class="table-wrap">
  <table class="table">
    <thead><tr><th>Name</th><th>Email</th><th>Role</th><th class="num">Stories</th><th>Last sign-in</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($items as $u): $isSelf = (int) $u['id'] === $me; ?>
      <tr>
        <td>
          <span class="strong"><?= e($u['name']) ?></span>
          <?php if ($isSelf): ?><span class="pill pill--draft">you</span><?php endif; ?>
        </td>
        <td class="tiny"><?= e($u['email']) ?></td>
        <td colspan="2">
          <form action="<?= url('admin/team/update/' . $u['id']) ?>" method="post" class="roleform">
            <?= csrf_field() ?>
            <select name="role">
              <option value="editor" <?= $u['role'] === 'editor' ? 'selected' : '' ?>>editor</option>
              <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>admin</option>
            </select>
            <input type="password" name="password" placeholder="new password (optional)" minlength="10" autocomplete="new-password">
            <button class="btn btn--ghost btn--sm" type="submit">Save</button>
          </form>
        </td>
        <td class="tiny"><?= $u['last_login_at'] ? e(human_date($u['last_login_at'])) : 'never' ?></td>
        <td class="row-actions">
          <?php if (!$isSelf): ?>
          <form action="<?= url('admin/team/delete/' . $u['id']) ?>" method="post" onsubmit="return confirm('Remove <?= e(addslashes($u['name'])) ?> from the team?');">
            <?= csrf_field() ?>
            <button class="linkbtn linkbtn--danger" type="submit">Remove</button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>

<section class="panel">
  <div class="panel__head"><h2>Add someone</h2></div>
  <form action="<?= url('admin/team/store') ?>" method="post" class="upload">
    <?= csrf_field() ?>
    <input type="text" name="name" placeholder="Full name" required>
    <input type="email" name="email" placeholder="Email" required>
    <select name="role">
      <option value="editor">editor</option>
      <option value="admin">admin</option>
    </select>
    <input type="password" name="password" placeholder="Password (10+ chars)" required minlength="10" autocomplete="new-password">
    <button class="btn" type="submit">Create account</button>
  </form>
</section>
