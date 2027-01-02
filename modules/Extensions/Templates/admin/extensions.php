<?php if (empty($selectedModule)): ?>
  <h2><?= e(t('extensions')) ?></h2>
  <div class="dashboard-grid">
    <?php foreach (($modules ?? []) as $module): ?>
      <article class="card dashboard-card dashboard-nav-card">
        <a class="dashboard-nav-link" href="<?= e(base_path()) ?>/admin/extensions?module=<?= e(rawurlencode((string) $module['id'])) ?>&amp;lang=<?= e(current_locale()) ?>">
          <?= $module['svg_icon'] ?? '' ?>
          <h3><?= e($module['name']) ?></h3>
        </a>
      </article>
    <?php endforeach; ?>
  </div>
<?php else: ?>
  <h2><?= e($selectedModule['name']) ?> (<?= e($selectedModule['id']) ?> v<?= e((string) $selectedModule['version']) ?>)</h2>
  <?php if ((string) ($selectedModule['desc'] ?? '') !== ''): ?>
    <p class="text-light"><?= e($selectedModule['desc']) ?></p>
  <?php endif; ?>
  <ot-tabs class="settings-tabs">
    <div role="tablist">
      <button type="button" role="tab" aria-selected="true"><?= e(t('module_settings')) ?></button>
      <button type="button" role="tab" aria-selected="false"><?= e(t('extensions_lang')) ?></button>
    </div>
    <div role="tabpanel">
      <form method="post" action="<?= e(base_path()) ?>/admin/extensions/settings?lang=<?= e(current_locale()) ?>">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="module" value="<?= e($selectedModule['id']) ?>">
        <input type="hidden" name="enabled" value="0">
        <fieldset>
          <legend><?= e(t('module_settings')) ?></legend>
          <?php foreach (($provider_field_sets ?? []) as $fieldSet): ?>
            <?php
              $provider_fields = $fieldSet['provider_fields'] ?? [];
              $provider_field_values = $fieldSet['provider_field_values'] ?? [];
              $provider_field_secret_set = $fieldSet['provider_field_secret_set'] ?? [];
              $provider_id = $fieldSet['provider_id'] ?? '';
            ?>
            <?php include partial_file('_provider_fields.php'); ?>
          <?php endforeach; ?>
          <div data-field>
            <label>
              <input type="checkbox" role="switch" name="enabled" value="1" <?= $selectedModule['enabled'] ? 'checked' : '' ?>>
              <?= e(t('extensions_enabled')) ?>
            </label>
          </div>
        </fieldset>
        <button type="submit"><?= e(t('save')) ?></button>
      </form>
    </div>
    <div role="tabpanel" hidden>
      <form method="get" action="<?= e(base_path()) ?>/admin/extensions">
        <input type="hidden" name="module" value="<?= e($selectedModule['id']) ?>">
        <div data-field>
          <label for="ext_lang_select"><?= e(t('extensions_lang')) ?></label>
          <select id="ext_lang_select" name="lang" onchange="this.form.submit()">
            <?php foreach (($selectedModule['lang_locales'] ?? []) as $loc): ?>
              <option value="<?= e($loc) ?>" <?= ($editLocale ?? '') === $loc ? 'selected' : '' ?>><?= e(locale_label($loc)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </form>
      <form method="post" action="<?= e(base_path()) ?>/admin/extensions/lang?lang=<?= e($editLocale ?? current_locale()) ?>">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="module" value="<?= e($selectedModule['id']) ?>">
        <input type="hidden" name="locale" value="<?= e($editLocale ?? current_locale()) ?>">
        <fieldset>
          <legend><?= e(t('extensions_lang')) ?> — <?= e(locale_label((string) ($editLocale ?? ''))) ?></legend>
          <?php if (!empty($selectedModule['lang_locales'])): ?>
            <?php foreach (($langValues ?? []) as $key => $value): ?>
              <div data-field>
                <label for="ext_<?= e($selectedModule['id']) ?>_<?= e($key) ?>"><?= e($key) ?></label>
                <input id="ext_<?= e($selectedModule['id']) ?>_<?= e($key) ?>" name="strings[<?= e($key) ?>]" value="<?= e((string) $value) ?>">
              </div>
            <?php endforeach; ?>
            <button type="submit"><?= e(t('save')) ?></button>
          <?php else: ?>
            <p class="text-light"><?= e(t('extensions_no_lang')) ?></p>
          <?php endif; ?>
        </fieldset>
      </form>
    </div>
  </ot-tabs>
<?php endif; ?>
