<?php
/** @var array|null $post */ /** @var array $categories */ /** @var array $media */
/** @var string|null $error */ /** @var array|null $flash */ /** @var array|null $old */
$old ??= [];
$val = static function (string $key, $default = '') use ($old, $post) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }
    return $post[$key] ?? $default;
};
$isEdit = $post !== null;
$publishedLocal = $val('published_at') ? date('Y-m-d H:i', strtotime($val('published_at') . ' UTC')) : '';

/* an image uploaded from this editor with "use as lead" arrives via the session */
$uploadedNow = $_SESSION['sekundefm_last_upload'] ?? null;
unset($_SESSION['sekundefm_last_upload']);
$imageVal = trim((string) $val('image'));
if ($imageVal === '' && $uploadedNow) {
    $imageVal = (string) $uploadedNow;
}
$imageState = 'empty';
if ($imageVal !== '') {
    $imageState = media_exists($imageVal) ? 'ok' : 'missing';
}
?>
<?php if ($flash): ?><div class="alert alert--<?= $flash['type'] === 'error' ? 'error' : 'ok' ?>"><?= e($flash['msg']) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert--error"><?= e($error) ?></div><?php endif; ?>

<div class="page-head">
  <h1><?= $isEdit ? 'Edit story' : 'New story' ?></h1>
  <div class="page-head__actions">
    <?php if ($isEdit): ?><a class="btn btn--ghost" href="<?= e(App\Models\Post::permalink($post)) ?>" target="_blank" rel="noopener">View</a><?php endif; ?>
    <button class="btn" type="submit" form="storyForm"><?= $isEdit ? 'Save changes' : 'Create story' ?></button>
  </div>
</div>

<form id="storyForm" method="post" class="editor"
      action="<?= $isEdit ? url('admin/posts/update/' . $post['id']) : url('admin/posts/store') ?>">
  <?= csrf_field() ?>

  <div class="editor__main">
    <div class="panel">
      <label class="field">
        <span>Headline</span>
        <input type="text" name="title" id="title" value="<?= e((string) $val('title')) ?>" required maxlength="255" autofocus>
      </label>

      <div class="field-row">
        <label class="field">
          <span>URL slug</span>
          <input type="text" name="slug" id="slug" value="<?= e((string) $val('slug')) ?>" placeholder="auto from headline">
        </label>
        <label class="field">
          <span>Published at <em class="muted">(Ghana time)</em></span>
          <input type="datetime-local" name="published_at" value="<?= e($publishedLocal) ?>">
        </label>
      </div>

      <label class="field">
        <span>Standfirst / dek <em class="muted">optional summary under the headline</em></span>
        <textarea name="dek" rows="2" maxlength="500"><?= e((string) $val('dek')) ?></textarea>
      </label>

      <label class="field">
        <span>Story body <em class="muted">HTML allowed: &lt;p&gt;, &lt;h2&gt;, &lt;blockquote&gt;, &lt;ul&gt;, &lt;a&gt;, &lt;img&gt;</em></span>
        <textarea name="body" id="bodyText" rows="22" class="mono" required><?= e((string) $val('body')) ?></textarea>
      </label>
    </div>

    <div class="panel">
      <div class="panel__head"><h2>SEO</h2><span class="tiny">search engines use these</span></div>
      <label class="field">
        <span>SEO title <em class="muted">max 60 chars</em></span>
        <input type="text" name="seo_title" maxlength="255" value="<?= e((string) $val('seo_title')) ?>" data-count="60">
      </label>
      <label class="field">
        <span>Meta description <em class="muted">max 155 chars</em></span>
        <textarea name="seo_description" rows="3" maxlength="320" data-count="155"><?= e((string) $val('seo_description')) ?></textarea>
      </label>
    </div>
  </div>

  <aside class="editor__side">
    <div class="panel">
      <div class="panel__head"><h2>Publish</h2></div>
      <label class="field">
        <span>Status</span>
        <select name="status">
          <?php foreach (['draft' => 'Draft', 'published' => 'Published', 'scheduled' => 'Scheduled'] as $k => $label): ?>
            <option value="<?= $k ?>" <?= $val('status', 'draft') === $k ? 'selected' : '' ?>><?= $label ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label class="check"><input type="checkbox" name="is_breaking" value="1" <?= $val('is_breaking') ? 'checked' : '' ?>> Show in the breaking ticker</label>
      <label class="check"><input type="checkbox" name="is_featured" value="1" <?= $val('is_featured') ? 'checked' : '' ?>> Feature on the home page</label>
    </div>

    <div class="panel">
      <div class="panel__head"><h2>Section</h2></div>
      <label class="field">
        <select name="category_id">
          <option value="">— none —</option>
          <?php foreach ($categories as $c): ?>
            <option value="<?= (int) $c['id'] ?>" <?= (int) $val('category_id') === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>

    <div class="panel">
      <div class="panel__head"><h2>Lead image</h2></div>
      <label class="field">
        <span>Image path</span>
        <input type="text" name="image" id="imagePath" value="<?= e($imageVal) ?>" placeholder="uploads/2026/12/…-800.webp">
      </label>
      <?php if ($imageState === 'ok'): ?>
        <p class="tiny ok-mark">✓ file found on disk</p>
      <?php elseif ($imageState === 'missing'): ?>
        <p class="tiny warn-mark">⚠ that file is not in <code>uploads/</code> — the story will save without an image. Pick one below.</p>
      <?php endif; ?>

      <form action="<?= url('admin/media/upload') ?>" method="post" enctype="multipart/form-data" class="insert-upload">
        <?= csrf_field() ?>
        <input type="hidden" name="use" value="lead">
        <input type="hidden" name="return" value="<?= e($isEdit ? 'admin/posts/edit/' . $post['id'] : 'admin/posts/create') ?>">
        <input type="file" name="image" accept="image/*" required>
        <button class="btn btn--ghost btn--sm" type="submit">Upload and use as lead</button>
      </form>

      <?php if ($imageVal): ?>
        <img class="preview" id="imagePreview" src="<?= e(media_url($imageVal)) ?>" alt="">
      <?php else: ?>
        <img class="preview" id="imagePreview" src="<?= asset('img/placeholder.svg') ?>" alt="" hidden>
      <?php endif; ?>
      <label class="field">
        <span>Credit</span>
        <input type="text" name="image_credit" value="<?= e((string) $val('image_credit')) ?>" placeholder="Photo: GNA">
      </label>

      <?php if ($media): ?>
      <p class="tiny" style="margin:10px 0 0">Click a photo to use it as the <strong>lead</strong> image (the big one at the top of the story).</p>
      <div class="picker">
        <?php foreach ($media as $m): ?>
          <button type="button" class="picker__item" data-path="<?= e($m['path']) ?>" title="<?= e($m['path']) ?>">
            <img src="<?= e(media_url($m['path'])) ?>" alt="" loading="lazy">
          </button>
        <?php endforeach; ?>
      </div>
      <p class="tiny"><a href="<?= url('admin/media') ?>">Upload a new image &rarr;</a></p>
      <?php else: ?>
      <p class="tiny"><a href="<?= url('admin/media') ?>">Upload an image &rarr;</a></p>
      <?php endif; ?>
    </div>

    <div class="panel">
      <div class="panel__head"><h2>Insert into story</h2><span class="tiny">click a photo</span></div>
      <p class="tiny" style="margin:0 0 8px">Puts a captioned figure at the cursor in the body.</p>
      <?php if ($media): ?>
      <div class="picker picker--insert">
        <?php foreach ($media as $m): ?>
          <button type="button" class="picker__item" data-insert="<?= e(media_url($m['path'])) ?>" data-alt="<?= e($m['alt'] ?? '') ?>" title="Insert <?= e($m['path']) ?>">
            <img src="<?= e(media_url($m['path'])) ?>" alt="" loading="lazy">
          </button>
        <?php endforeach; ?>
      </div>
      <?php else: ?>
        <p class="tiny">No media yet — upload one below.</p>
      <?php endif; ?>

      <form action="<?= url('admin/media/upload') ?>" method="post" enctype="multipart/form-data" class="insert-upload">
        <?= csrf_field() ?>
        <input type="hidden" name="return" value="<?= e($isEdit ? 'admin/posts/edit/' . $post['id'] : 'admin/posts/create') ?>">
        <input type="file" name="image" accept="image/*" required>
        <input type="text" name="alt" placeholder="Alt text">
        <button class="btn btn--ghost btn--sm" type="submit">Upload new</button>
      </form>
    </div>
  </aside>

  <div class="editor__foot">
    <button class="btn" type="submit"><?= $isEdit ? 'Save changes' : 'Create story' ?></button>
    <a class="btn btn--ghost" href="<?= url('admin/posts') ?>">Cancel</a>
    <?php if ($isEdit): ?>
      <form action="<?= url('admin/posts/delete/' . $post['id']) ?>" method="post" onsubmit="return confirm('Delete permanently?');" class="inline">
        <?= csrf_field() ?>
        <button type="submit" class="linkbtn linkbtn--danger">Delete story</button>
      </form>
    <?php endif; ?>
  </div>
</form>

<script nonce="<?= csp_nonce() ?>">
  // slug suggestion from the headline
  var title = document.getElementById('title'), slug = document.getElementById('slug');
  if (title && slug) {
    title.addEventListener('blur', function () {
      if (slug.value.trim() !== '') return;
      slug.value = title.value.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
    });
  }
  // character counters
  document.querySelectorAll('[data-count]').forEach(function (el) {
    var max = parseInt(el.dataset.count, 10), out = document.createElement('em');
    out.className = 'count'; el.parentNode.appendChild(out);
    var tick = function () {
      var n = el.value.length;
      out.textContent = n + '/' + max;
      out.classList.toggle('is-over', n > max);
    };
    el.addEventListener('input', tick); tick();
  });
  // media picker for the lead image
  var pathInput = document.getElementById('imagePath'), preview = document.getElementById('imagePreview');
  document.querySelectorAll('.picker__item').forEach(function (btn) {
    if (btn.dataset.insert) return;
    btn.addEventListener('click', function () {
      pathInput.value = btn.dataset.path;
      if (preview) { preview.src = btn.querySelector('img').src; preview.hidden = false; }
    });
  });

  // insert a captioned figure into the story body at the cursor
  var body = document.getElementById('bodyText');
  document.querySelectorAll('.picker__item[data-insert]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (!body) return;
      var url = btn.dataset.insert;
      var alt = window.prompt('Describe the photo for screen readers and search engines (alt text):', btn.dataset.alt || '');
      if (alt === null) return;
      var caption = window.prompt('Caption under the photo (leave blank for none):', '');
      var html = '<figure>\n  <img src="' + url + '" alt="' + alt.replace(/"/g, '&quot;') + '" width="800">\n' +
                 (caption && caption.trim() !== '' ? '  <figcaption>' + caption + '</figcaption>\n' : '') +
                 '</figure>\n';
      var start = body.selectionStart || 0, end = body.selectionEnd || 0;
      body.value = body.value.slice(0, start) + html + body.value.slice(end);
      body.focus();
      body.selectionStart = body.selectionEnd = start + html.length;
    });
  });
</script>
