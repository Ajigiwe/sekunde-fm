<?php declare(strict_types=1); ?>
<div class="container error-page">
  <h1><?= (int) ($code ?? 500) ?></h1>
  <p><?= e($message ?: 'Something went wrong on our side.') ?></p>
  <p><a class="btn" href="<?= url('/') ?>">Back to the homepage</a></p>
</div>
