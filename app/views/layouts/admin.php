<?php
/** @var string $content */
/** @var array|null $user */
$isLoggedIn = !empty($user);
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Admin — <?= e($settings['site_name'] ?? 'Sekunde FM') ?></title>
<link rel="stylesheet" href="<?= asset('css/admin.css') ?>">
</head>
<body class="<?= $isLoggedIn ? 'admin' : 'admin admin--guest' ?>">
<?php if ($isLoggedIn): ?>
<aside class="side">
  <a class="side__brand" href="<?= url('admin/') ?>">
    <?php if ($sideLogo = brand_asset('logo-inverse.svg') ?: brand_asset('logo.svg')): ?>
      <img class="side__logo" src="<?= e($sideLogo) ?>" alt="Sekunde FM" width="43" height="30"><small>admin</small>
    <?php else: ?>
      SEKUNDE<span>FM</span><small>admin</small>
    <?php endif; ?>
  </a>
  <nav class="side__nav">
    <a href="<?= url('admin/') ?>" class="<?= str_ends_with($_SERVER['REQUEST_URI'], '/admin/') ? 'is-active' : '' ?>">Dashboard</a>
    <a href="<?= url('admin/posts') ?>">Stories</a>
    <a href="<?= url('admin/posts/create') ?>">New story</a>
    <a href="<?= url('admin/media') ?>">Media</a>
    <a href="<?= url('admin/categories') ?>">Sections</a>
    <a href="<?= url('admin/traffic') ?>">Traffic</a>
    <?php if (can('edit_users')): ?><a href="<?= url('admin/team') ?>">Team</a><?php endif; ?>
    <?php if (can('manage_options')): ?><a href="<?= url('admin/settings') ?>">Settings</a><?php endif; ?>
    <?php if (can('manage_options')): ?><a href="<?= url('admin/backups') ?>">Backups</a><?php endif; ?>
    <?php if (can('manage_options')): ?><a href="<?= url('admin/deploy') ?>">Deploy</a><?php endif; ?>
  </nav>
  <div class="side__foot">
    <a href="<?= url('/') ?>" target="_blank" rel="noopener">View site &nearr;</a>
    <form action="<?= url('admin/logout') ?>" method="post">
      <?= csrf_field() ?>
      <button type="submit" class="linkbtn">Sign out</button>
    </form>
    <span class="side__user"><?= e($user['name']) ?></span>
  </div>
</aside>
<div class="shell">
  <header class="shell__bar">
    <button class="side__toggle" id="sideToggle" type="button" aria-label="Menu">☰</button>
    <strong><?= e($settings['site_name'] ?? 'Sekunde FM') ?></strong>
    <span class="shell__hint"><?= e($user['role']) ?></span>
  </header>
  <main class="shell__main">
<?php else: ?>
  <main class="guest">
<?php endif; ?>
<?= $content ?>
<?php if ($isLoggedIn): ?>
  </main>
</div>
<script nonce="<?= csp_nonce() ?>">
  var t = document.getElementById('sideToggle');
  if (t) t.addEventListener('click', function () { document.body.classList.toggle('side-open'); });
</script>
<?php else: ?>
  </main>
<?php endif; ?>
</body>
</html>
