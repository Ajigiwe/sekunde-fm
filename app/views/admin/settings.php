<?php /** @var array $settings */ /** @var string|null $error */ ?>
<?php if ($flash): ?><div class="alert alert--<?= $flash['type'] === 'error' ? 'error' : 'ok' ?>"><?= e($flash['msg']) ?></div><?php endif; ?>

<div class="page-head"><h1>Settings</h1></div>

<form action="<?= url('admin/settings') ?>" method="post" class="split">
  <?= csrf_field() ?>
  <section class="panel">
    <div class="panel__head"><h2>Station</h2></div>
    <label class="field"><span>Site name</span><input type="text" name="site_name" value="<?= e($settings['site_name'] ?? '') ?>"></label>
    <label class="field"><span>Tagline</span><input type="text" name="tagline" value="<?= e($settings['tagline'] ?? '') ?>"></label>
    <label class="field">
      <span>Live stream URL <em class="muted">Icecast / Shoutcast — enables the player on /listen</em></span>
      <input type="url" name="stream_url" value="<?= e($settings['stream_url'] ?? '') ?>" placeholder="https://example.com:8000/stream">
    </label>
  </section>

  <section class="panel">
    <div class="panel__head"><h2>Social accounts</h2><span class="tiny">shown in the footer; leave blank to hide</span></div>
    <?php
    $socials = [
        'social_facebook'  => ['Facebook', 'https://facebook.com/yourpage'],
        'social_x'         => ['X (Twitter)', 'https://x.com/yourhandle'],
        'social_instagram' => ['Instagram', 'https://instagram.com/yourhandle'],
        'social_youtube'   => ['YouTube', 'https://www.youtube.com/@yourchannel'],
        'social_tiktok'    => ['TikTok', 'https://www.tiktok.com/@yourhandle'],
        'social_whatsapp'  => ['WhatsApp channel', 'https://whatsapp.com/channel/...'],
    ];
    foreach ($socials as $key => [$label, $example]): ?>
      <label class="field"><span><?= e($label) ?></span>
        <input type="url" name="<?= e($key) ?>" value="<?= e($settings[$key] ?? '') ?>" placeholder="<?= e($example) ?>">
      </label>
    <?php endforeach; ?>
  </section>

  <section class="panel">
    <div class="panel__head"><h2>Brand colours</h2><span class="tiny">used by the public site</span></div>
    <div class="field-row">
      <label class="field"><span>Accent</span><input type="color" name="primary_color" value="<?= e($settings['primary_color'] ?? '#2707EB') ?>"></label>
      <label class="field"><span>Alert</span><input type="color" name="alert_color" value="<?= e($settings['alert_color'] ?? '#C1121F') ?>"></label>
    </div>
    <div class="field-row">
      <label class="field"><span>Navy</span><input type="color" name="navy" value="<?= e($settings['navy'] ?? '#001428') ?>"></label>
      <label class="field"><span>Gold</span><input type="color" name="accent_gold" value="<?= e($settings['accent_gold'] ?? '#FFC83C') ?>"></label>
    </div>
    <button class="btn" type="submit">Save settings</button>
  </section>
</form>

<section class="panel">
  <div class="panel__head"><h2>Change password</h2></div>
  <form action="<?= url('admin/settings/password') ?>" method="post" class="password-form">
    <?= csrf_field() ?>
    <label class="field"><span>Current password</span><input type="password" name="current" required autocomplete="current-password"></label>
    <div class="field-row">
      <label class="field"><span>New password <em class="muted">min 10 characters</em></span><input type="password" name="new" required minlength="10" autocomplete="new-password"></label>
      <label class="field"><span>Confirm new password</span><input type="password" name="confirm" required minlength="10" autocomplete="new-password"></label>
    </div>
    <button class="btn btn--ghost" type="submit">Change password</button>
  </form>
</section>
