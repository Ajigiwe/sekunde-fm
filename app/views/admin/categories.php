<?php /** @var array $items */ ?>
<?php if ($flash): ?><div class="alert alert--<?= $flash['type'] === 'error' ? 'error' : 'ok' ?>"><?= e($flash['msg']) ?></div><?php endif; ?>

<div class="page-head"><h1>Sections</h1></div>

<section class="panel">
  <div class="panel__head"><h2>Existing</h2><span class="tiny">order controls the navigation</span></div>
  <table class="table">
    <thead><tr><th>Name</th><th>Slug</th><th>Description</th><th class="num">Order</th><th class="num">Stories</th><th>Active</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($items as $c): ?>
      <tr>
        <form action="<?= url('admin/categories/save') ?>" method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
          <td><input type="text" name="name" value="<?= e($c['name']) ?>" required></td>
          <td class="tiny"><?= e($c['slug']) ?></td>
          <td><input type="text" name="description" value="<?= e($c['description'] ?? '') ?>" placeholder="optional"></td>
          <td class="num"><input type="number" name="position" value="<?= (int) $c['position'] ?>" class="narrow"></td>
          <td class="num"><?= (int) $c['post_count'] ?></td>
          <td><input type="checkbox" name="is_active" value="1" <?= $c['is_active'] ? 'checked' : '' ?>></td>
          <td><button class="linkbtn" type="submit">Save</button></td>
        </form>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>

<section class="panel">
  <div class="panel__head"><h2>Add a section</h2></div>
  <form action="<?= url('admin/categories/save') ?>" method="post" class="upload">
    <?= csrf_field() ?>
    <input type="text" name="name" placeholder="Section name" required>
    <input type="text" name="description" placeholder="Description (optional)">
    <input type="number" name="position" placeholder="Order" class="narrow" value="10">
    <label class="check"><input type="checkbox" name="is_active" value="1" checked> Active</label>
    <button class="btn" type="submit">Add</button>
  </form>
  <p class="tiny">A section with zero stories is hidden from the navigation automatically, and its archive is set to <code>noindex</code> — no empty pages in Google.</p>
</section>
