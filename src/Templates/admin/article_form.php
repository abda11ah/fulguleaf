<h2><?= e(t($article ? 'edit_article' : 'new_article')) ?></h2>
<?php if (!empty($error)): ?>
  <p role="alert" data-variant="danger"><?= e($error) ?></p>
<?php endif; ?>
<form method="post" action="<?= e(base_path()) ?><?= $article ? '/admin/articles/' . (int) $article['id'] : '/admin/articles' ?>?lang=<?= e(current_locale()) ?>"<?= $article ? '' : ' data-slug-autocomplete="' . e(base_path() . '/admin/slug?type=article&lang=' . current_locale()) . '"' ?>>
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
  <?php if (!empty($origin)): ?><input type="hidden" name="origin" value="<?= e($origin) ?>"><?php endif; ?>
  <div data-field>
    <label for="title"><?= e(t('title')) ?></label>
    <input id="title" name="title" required value="<?= e($old['title'] ?? '') ?>">
  </div>
  <div data-field>
    <label for="slug"><?= e(t('slug')) ?></label>
    <input id="slug" name="slug" value="<?= e($old['slug'] ?? '') ?>">
  </div>
  <div data-field>
    <label for="category_id"><?= e(t('category')) ?></label>
    <select id="category_id" name="category_id" required>
      <option value=""><?= e(t('choose_category')) ?></option>
      <?php foreach ($categories as $cat): ?>
        <option value="<?= (int) $cat['id'] ?>" <?= ((string) ($old['category_id'] ?? '') === (string) $cat['id']) ? 'selected' : '' ?>><?= e($cat['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div data-field>
    <label for="published_at"><?= e(t('published_at')) ?></label>
    <input id="published_at" name="published_at" type="datetime-local" step="1" value="<?= e($old['published_at'] ?? '') ?>">
  </div>
  <input type="hidden" name="in_menu" value="0">
  <div data-field>
    <label><input type="checkbox" name="in_menu" value="1" <?= !empty($old['in_menu']) ? 'checked' : '' ?>> <?= e(t('in_menu')) ?></label>
  </div>
  <div data-field>
    <span class="field-label"><?= e(t('body')) ?></span>
    <?= isset($rich_editor_field) ? $rich_editor_field('body', (string) ($old['body_html'] ?? ''), t('body')) : '' ?>
  </div>
  <div class="hstack">
    <button type="submit"><?= e(t('save')) ?></button>
    <a class="button outline" href="<?= e(url(!empty($origin) ? $origin : '/admin/articles?lang=' . current_locale())) ?>"><?= e(t('cancel')) ?></a>
  </div>
</form>
