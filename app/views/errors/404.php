<?php /** @var int $code */ ?>
<div class="container error-page">
  <h1><?= (int) ($code ?? 404) ?></h1>
  <p>We could not find that page. It may have moved, or the link is wrong.</p>
  <p><a class="btn" href="<?= url('/') ?>">Back to the homepage</a></p>
</div>
