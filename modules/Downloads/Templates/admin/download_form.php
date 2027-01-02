<h2><?= e(t($download ? 'edit_download' : 'new_download')) ?></h2>
<?php if (!empty($error)): ?>
  <p role="alert" data-variant="danger"><?= e($error) ?></p>
<?php endif; ?>
<form method="post" action="<?= e(base_path()) ?><?= $download ? '/admin/downloads/' . (int) $download['id'] : '/admin/downloads' ?>?lang=<?= e(current_locale()) ?>" enctype="multipart/form-data">
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
  <div data-field>
    <label for="title"><?= e(t('title')) ?></label>
    <input id="title" name="title" required value="<?= e($old['title'] ?? '') ?>">
  </div>
  <div data-field>
    <span class="field-label"><?= e(t('description')) ?></span>
    <?= isset($rich_editor_field) ? $rich_editor_field('description', (string) ($old['description'] ?? ''), t('description')) : '' ?>
  </div>
  <div data-field>
    <label for="download_file"><?= e(t('file')) ?><?= $download ? ' (' . e($download['original_name']) . ')' : '' ?></label>
    <ot-upload>
      <div data-field class="vstack">
        <input id="download_file" type="file" name="file" <?= $download ? '' : 'required' ?> hidden>
        <button type="button" class="ghost"><?= e(t('upload')) ?></button>
        <div data-files>
          <small data-hint><?= e(t('download_hint')) ?></small>
        </div>
      </div>
    </ot-upload>
  </div>
  <div class="hstack">
    <button type="submit"><?= e(t('save')) ?></button>
    <a class="button outline" href="<?= e(base_path()) ?>/admin/downloads?lang=<?= e(current_locale()) ?>"><?= e(t('cancel')) ?></a>
  </div>
</form>
