<?php /** @var string|null $error */ /** @var string $email */ ?>
<div class="login">
  <div class="login__card">
    <div class="login__brand">SEKUNDE<span>FM</span></div>
    <p class="login__hint">Newsroom sign in</p>

    <?php if (!empty($error)): ?>
      <div class="alert alert--error"><?= e($error) ?></div>
    <?php endif; ?>

    <form action="<?= url('admin/login') ?>" method="post" autocomplete="on">
      <?= csrf_field() ?>
      <label>
        Email
        <input type="email" name="email" value="<?= e($email) ?>" required autofocus autocomplete="username">
      </label>
      <label>
        Password
        <input type="password" name="password" required autocomplete="current-password">
      </label>
      <button class="btn btn--block" type="submit">Sign in</button>
    </form>
    <p class="login__foot">Locked after 6 failed attempts for 15 minutes.</p>
  </div>
</div>
