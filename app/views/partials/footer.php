<?php
/** @var array $navCats */
/** @var array $settings */
?>
<footer class="footer">
  <div class="container footer__grid">
    <div class="footer__col">
      <?php if ($footerLogo = brand_asset('logo-inverse.svg') ?: brand_asset('logo.svg')): ?>
        <img class="footer__logo" src="<?= e($footerLogo) ?>" alt="Sekunde FM" width="69" height="48">
      <?php else: ?>
        <div class="footer__brand">SEKUNDE<span>FM</span></div>
      <?php endif; ?>
      <p class="footer__tag"><?= e($settings['tagline'] ?? 'Adze Papa Aba Fie') ?></p>
      <p class="footer__text">News, sports and conversation from the Western Region and across Ghana.</p>
    </div>

    <div class="footer__col">
      <h3>Sections</h3>
      <ul>
        <?php foreach (array_slice($navCats, 0, 6) as $cat): ?>
          <li><a href="<?= url('category/' . $cat['slug'] . '/') ?>"><?= e($cat['name']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </div>

    <div class="footer__col">
      <h3>Sekunde FM</h3>
      <ul>
        <li><a href="<?= url('page/about/') ?>">About us</a></li>
        <li><a href="<?= url('page/contact/') ?>">Contact</a></li>
        <li><a href="<?= url('page/advertise/') ?>">Advertise</a></li>
        <li><a href="<?= url('page/privacy/') ?>">Privacy policy</a></li>
        <li><a href="<?= url('listen/') ?>">Listen live</a></li>
      </ul>
    </div>

    <div class="footer__col">
      <h3>Follow</h3>
      <ul class="footer__social">
        <li><a href="#">Facebook</a></li>
        <li><a href="#">X (Twitter)</a></li>
        <li><a href="#">Instagram</a></li>
        <li><a href="#">YouTube</a></li>
        <li><a href="#">WhatsApp</a></li>
      </ul>
    </div>
  </div>

  <div class="footer__bottom">
    <div class="container footer__bottom-inner">
      <span>&copy; <?= date('Y') ?> <?= e($settings['site_name'] ?? 'Sekunde FM') ?>. All rights reserved.</span>
      <span>Built for speed. Hosted in Ghana-friendly cache.</span>
    </div>
  </div>
</footer>
