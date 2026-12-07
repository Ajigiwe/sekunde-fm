<?php
/** @var array $navCats */
/** @var array $settings */
/** @var array|null $ticker */
$tickerItems = $ticker ?? [];
$tickerLabel = $tickerLabel ?? 'Latest';
$activeCat = $activeCat ?? null;
?>
<div class="topbar">
  <div class="container topbar__inner">
    <span class="topbar__date"><?= e((new DateTimeImmutable('now', new DateTimeZone('Africa/Accra')))->format('l, j F Y')) ?></span>
    <ul class="topbar__links">
      <li><a href="<?= url('page/about/') ?>">About</a></li>
      <li><a href="<?= url('page/contact/') ?>">Contact</a></li>
      <li><a href="<?= url('page/advertise/') ?>">Advertise</a></li>
    </ul>
    <div class="topbar__right">
      <a class="topbar__social" href="#" aria-label="Facebook">FB</a>
      <a class="topbar__social" href="#" aria-label="X">X</a>
      <a class="topbar__social" href="#" aria-label="Instagram">IG</a>
      <a class="topbar__social" href="#" aria-label="YouTube">YT</a>
      <form class="topbar__search" action="<?= url('search/') ?>" method="get" role="search">
        <input type="search" name="q" placeholder="Search" aria-label="Search Sekunde FM">
      </form>
    </div>
  </div>
</div>

<div class="progress" id="progress" aria-hidden="true"></div>

<header class="masthead" id="masthead">
  <div class="container masthead__inner">
    <a class="logo" href="<?= url('/') ?>">
      <?php if ($logoImg = brand_asset('logo.svg')): ?>
        <img class="logo__img" src="<?= e($logoImg) ?>" alt="Sekunde FM" width="80" height="56">
      <?php else: ?>
        <span class="logo__mark">SEKUNDE<span class="logo__fm">FM</span></span>
      <?php endif; ?>
      <span class="logo__tag"><?= e($settings['tagline'] ?? 'Adze Papa Aba Fie') ?></span>
    </a>

    <div class="masthead__actions">
      <a class="listen" href="<?= url('listen/') ?>">
        <span class="listen__dot" aria-hidden="true"></span> <span class="listen__text">Listen Live</span>
      </a>
      <button class="navtoggle" id="navtoggle" type="button" aria-expanded="false" aria-controls="catbar">
        <span></span><span></span><span></span>
        <span class="navtoggle__label">Sections</span>
      </button>
    </div>
  </div>
</header>

<nav class="catbar" id="catbar" aria-label="Sections">
  <div class="container catbar__inner">
    <a class="catbar__home" href="<?= url('/') ?>">Home</a>
    <?php foreach ($navCats as $cat): ?>
      <a class="<?= $activeCat === $cat['slug'] ? 'is-active' : '' ?>"
         href="<?= url('category/' . $cat['slug'] . '/') ?>"><?= e($cat['name']) ?></a>
    <?php endforeach; ?>
  </div>
</nav>

<?php if ($tickerItems): ?>
<div class="ticker" role="region" aria-label="Latest headlines">
  <div class="container ticker__inner">
    <span class="ticker__label"><?= e($tickerLabel) ?></span>
    <div class="ticker__track">
      <?php foreach ($tickerItems as $i => $item): ?>
        <a class="ticker__item<?= $i > 0 ? ' is-hidden' : '' ?>" href="<?= e(App\Models\Post::permalink($item)) ?>"><?= e($item['title']) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php endif; ?>
