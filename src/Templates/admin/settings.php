<h2><?= e(t('settings')) ?></h2>
<?php if (!empty($error)): ?>
  <p role="alert" data-variant="danger"><?= e($error) ?></p>
<?php endif; ?>
<?php $trixLabels = json_encode([
  'source' => t('trix_source'),
  'source_hint' => t('trix_source_hint'),
  'insert_image' => t('trix_insert_image'),
  'invalid_image' => t('trix_image_invalid'),
  'upload_failed' => t('upload_failed'),
  'align_left' => t('trix_align_left'),
  'align_center' => t('trix_align_center'),
  'align_right' => t('trix_align_right'),
  'align_justify' => t('trix_align_justify'),
], JSON_UNESCAPED_UNICODE); ?>
<?php $pwActive = !empty($password_error); ?>
<ot-tabs class="settings-tabs">
  <div role="tablist">
    <button type="button" role="tab" aria-selected="<?= $pwActive ? 'false' : 'true' ?>"><?= e(t('general')) ?></button>
    <button type="button" role="tab" aria-selected="false"><?= e(t('appearance')) ?></button>
    <button type="button" role="tab" aria-selected="false"><?= e(t('database')) ?></button>
    <button type="button" role="tab" aria-selected="false"><?= e(t('locale_locales')) ?></button>
    <button type="button" role="tab" aria-selected="<?= $pwActive ? 'true' : 'false' ?>"><?= e(t('security')) ?></button>
  </div>
  <div role="tabpanel"<?= $pwActive ? ' hidden' : '' ?>>
<form method="post" action="<?= e(base_path()) ?>/admin/settings?lang=<?= e(current_locale()) ?>">
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
  <fieldset>
    <legend><?= e(t('general')) ?></legend>
    <div data-field>
      <label for="site_title"><?= e(t('title')) ?></label>
      <input id="site_title" name="site_title" value="<?= e($settings['site_title'] ?? '') ?>" autocomplete="off">
    </div>
    <div data-field>
      <label for="base_url"><?= e(t('base_url')) ?></label>
      <input id="base_url" name="base_url" value="<?= e($base_url ?? '') ?>" autocomplete="off">
      <span data-hint><?= e(t('base_url_hint')) ?></span>
    </div>
  </fieldset>
  <button type="submit"><?= e(t('save')) ?></button>
</form>
  </div>
  <div role="tabpanel" hidden>
<form method="post" action="<?= e(base_path()) ?>/admin/settings?lang=<?= e(current_locale()) ?>" enctype="multipart/form-data">
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
  <fieldset>
    <legend><?= e(t('appearance')) ?></legend>
    <div data-field>
      <span class="field-label"><?= e(t('theme')) ?></span>
      <div class="theme-swatches" role="radiogroup" aria-label="<?= e(t('theme')) ?>">
        <?php $selectedTheme = (string) ($settings['theme'] ?? 'default'); ?>
        <?php foreach ($themes as $theme): ?>
          <?php $swatch = \Pluxleaf\Services\Settings::themeSwatch($theme); ?>
          <label class="theme-swatch" title="<?= e($theme) ?>">
            <input type="radio" name="theme" value="<?= e($theme) ?>" <?= $selectedTheme === $theme ? 'checked' : '' ?>>
            <svg viewBox="0 0 48 48" aria-hidden="true" focusable="false">
              <circle cx="24" cy="24" r="22" fill="<?= e($swatch['ring']) ?>"></circle>
              <circle cx="24" cy="24" r="16" fill="<?= e($swatch['fill']) ?>" stroke="<?= e($swatch['highlight']) ?>" stroke-width="2"></circle>
            </svg>
            <span class="visually-hidden"><?= e($theme) ?></span>
          </label>
        <?php endforeach; ?>
      </div>
      <span data-hint><?= e(t('theme_preview_hint')) ?></span>
    </div>
  </fieldset>

  <fieldset>
    <legend><?= e(t('website')) ?></legend>
    <div data-field>
      <span class="field-label"><?= e(t('header_html')) ?></span>
      <input id="header_html" type="hidden" name="header_html" value="<?= e(rich_text_with_base((string) ($settings['header_html'] ?? ''))) ?>">
      <trix-editor input="header_html" aria-label="<?= e(t('header_html')) ?>" data-trix-labels="<?= e($trixLabels) ?>" data-trix-upload-url="<?= e(base_path() . '/admin/trix-upload?lang=' . current_locale()) ?>"></trix-editor>
      <input type="file" class="trix-image-upload-input visually-hidden" accept="image/png,image/jpeg,image/gif,image/webp" tabindex="-1" aria-label="<?= e(t('trix_insert_image')) ?>">
    </div>
    <div data-field>
      <span class="field-label"><?= e(t('footer_html')) ?></span>
      <input id="footer_html" type="hidden" name="footer_html" value="<?= e(rich_text_with_base((string) ($settings['footer_html'] ?? ''))) ?>">
      <trix-editor input="footer_html" aria-label="<?= e(t('footer_html')) ?>" data-trix-labels="<?= e($trixLabels) ?>" data-trix-upload-url="<?= e(base_path() . '/admin/trix-upload?lang=' . current_locale()) ?>"></trix-editor>
      <input type="file" class="trix-image-upload-input visually-hidden" accept="image/png,image/jpeg,image/gif,image/webp" tabindex="-1" aria-label="<?= e(t('trix_insert_image')) ?>">
    </div>
    <div data-field>
      <label for="logo_file"><?= e(t('logo')) ?></label>
      <ot-upload>
        <div data-field class="vstack">
          <input id="logo_file" type="file" name="logo" accept="image/png,image/jpeg,image/gif,image/webp" hidden>
          <button type="button" class="ghost"><?= e(t('upload')) ?></button>
          <div data-files>
            <?php if (!empty($logo_exists)): ?>
              <img class="admin-logo-preview" src="<?= e(base_path()) ?>/site/logo?v=<?= e(rawurlencode((string) ($settings['logo_filename'] ?? ''))) ?>" alt="<?= e(t('logo_current')) ?>">
            <?php else: ?>
              <small data-hint><?= e(t('logo_hint')) ?></small>
            <?php endif; ?>
          </div>
        </div>
      </ot-upload>
    </div>
    <?php if (!empty($logo_exists)): ?>
      <input type="hidden" name="remove_logo" value="0">
      <div data-field>
        <label><input type="checkbox" name="remove_logo" value="1"> <?= e(t('logo_remove')) ?></label>
      </div>
    <?php endif; ?>
  </fieldset>

  <fieldset>
    <legend><?= e(t('menus')) ?></legend>
    <input type="hidden" name="sitemap_in_menu" value="0">
    <div data-field>
      <label><input type="checkbox" role="switch" name="sitemap_in_menu" value="1" <?= \Pluxleaf\Services\Settings::bool((string) ($settings['sitemap_in_menu'] ?? '1')) ? 'checked' : '' ?>> <?= e(t('sitemap_in_menu')) ?></label>
    </div>
    <input type="hidden" name="downloads_in_menu" value="0">
    <div data-field>
      <label><input type="checkbox" role="switch" name="downloads_in_menu" value="1" <?= \Pluxleaf\Services\Settings::bool((string) ($settings['downloads_in_menu'] ?? '1')) ? 'checked' : '' ?>> <?= e(t('downloads_in_menu')) ?></label>
    </div>
    <div data-field>
      <label for="mobile_menu_position"><?= e(t('mobile_menu_position')) ?></label>
      <select id="mobile_menu_position" name="mobile_menu_position">
        <option value="left" <?= ($settings['mobile_menu_position'] ?? 'right') === 'left' ? 'selected' : '' ?>><?= e(t('mobile_menu_left')) ?></option>
        <option value="right" <?= ($settings['mobile_menu_position'] ?? 'right') !== 'left' ? 'selected' : '' ?>><?= e(t('mobile_menu_right')) ?></option>
      </select>
    </div>
  </fieldset>
  <button type="submit"><?= e(t('save')) ?></button>
</form>

    </div>
    <div role="tabpanel" hidden>
<form method="post" action="<?= e(base_path()) ?>/admin/settings?lang=<?= e(current_locale()) ?>">
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
  <fieldset>
    <legend><?= e(t('database')) ?></legend>
    <div data-field>
      <label for="db_driver"><?= e(t('database_driver')) ?></label>
      <select id="db_driver" name="db_driver">
        <option value="sqlite" <?= ($db['driver'] ?? 'sqlite') === 'sqlite' ? 'selected' : '' ?>>SQLite</option>
        <option value="mariadb" <?= ($db['driver'] ?? '') === 'mariadb' ? 'selected' : '' ?>>MariaDB</option>
        <option value="pgsql" <?= ($db['driver'] ?? '') === 'pgsql' ? 'selected' : '' ?>>PostgreSQL</option>
      </select>
    </div>
    <div data-field data-db-for="sqlite"<?= ($db['driver'] ?? 'sqlite') === 'sqlite' ? '' : ' hidden' ?>>
      <label for="db_sqlite_path"><?= e(t('sqlite_file_path')) ?></label>
      <input id="db_sqlite_path" name="db_sqlite_path" value="<?= e($db['sqlite_path'] ?? '') ?>">
    </div>
    <div data-db-for="server"<?= ($db['driver'] ?? 'sqlite') === 'sqlite' ? ' hidden' : '' ?>>
    <div data-field>
      <label for="db_host"><?= e(t('host')) ?></label>
      <input id="db_host" name="db_host" value="<?= e($db['host'] ?? '') ?>">
    </div>
    <div data-field>
      <label for="db_port"><?= e(t('port')) ?></label>
      <input id="db_port" name="db_port" type="number" min="1" max="65535" step="1" value="<?= e($db['port'] ?? (($db['driver'] ?? '') === 'pgsql' ? '5432' : '3306')) ?>">
    </div>
    <div data-field>
      <label for="db_database"><?= e(t('database_name')) ?></label>
      <input id="db_database" name="db_database" value="<?= e($db['database'] ?? '') ?>">
    </div>
    <div data-field>
      <label for="db_user"><?= e(t('database_user')) ?></label>
      <input id="db_user" name="db_user" value="<?= e($db['user'] ?? '') ?>">
    </div>
    <div data-field>
      <label for="db_password"><?= e(t('database_password')) ?> (<?= $db_password_set ? e(t('secret_set')) : e(t('secret_unset')) ?>)</label>
      <input id="db_password" name="db_password" type="password" autocomplete="new-password" value="">
      <span data-hint><?= e(t('secret_write_only_hint')) ?></span>
    </div>
    </div>
    <div class="hstack">
      <button type="button" id="db_test" class="outline" data-test-db-url="<?= e(base_path()) ?>/admin/settings/test-db?lang=<?= e(current_locale()) ?>" data-fail-text="<?= e(t('db_test_failed')) ?>"><?= e(t('test_connection')) ?></button>
      <span id="db_test_result" role="status" aria-live="polite"></span>
    </div>
  </fieldset>
  <button type="submit"><?= e(t('save')) ?></button>
</form>

    </div>
    <div role="tabpanel" hidden>
<form method="post" action="<?= e(base_path()) ?>/admin/settings?lang=<?= e(current_locale()) ?>">
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
  <fieldset>
    <legend><?= e(t('locale_locales')) ?></legend>
    <div data-field>
      <label for="timezone"><?= e(t('timezone')) ?></label>
      <select id="timezone" name="timezone">
        <?php foreach (($timezones ?? []) as $tzId): ?>
          <option value="<?= e($tzId) ?>"<?= ($settings['timezone'] ?? 'UTC') === $tzId ? ' selected' : '' ?>><?= e($tzId) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div data-field>
      <label for="measurement_system"><?= e(t('measurement_system')) ?></label>
      <select id="measurement_system" name="measurement_system">
        <option value="metric"<?= ($settings['measurement_system'] ?? 'metric') === 'metric' ? ' selected' : '' ?>><?= e(t('measurement_metric')) ?></option>
        <option value="imperial"<?= ($settings['measurement_system'] ?? '') === 'imperial' ? ' selected' : '' ?>><?= e(t('measurement_imperial')) ?></option>
      </select>
    </div>
  </fieldset>
  <button type="submit"><?= e(t('save')) ?></button>
</form>

    </div>
    <div role="tabpanel"<?= $pwActive ? '' : ' hidden' ?>>
<form method="post" action="<?= e(base_path()) ?>/admin/settings?lang=<?= e(current_locale()) ?>">
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
  <fieldset>
    <legend><?= e(t('login_throttling')) ?></legend>
    <div data-field>
      <label for="login_max_attempts"><?= e(t('login_max_attempts')) ?></label>
      <input id="login_max_attempts" name="login_max_attempts" type="number" min="1" max="1000" step="1" required value="<?= e($settings['login_max_attempts'] ?? '5') ?>">
    </div>
    <div data-field>
      <label for="login_window_seconds"><?= e(t('login_window_seconds')) ?></label>
      <input id="login_window_seconds" name="login_window_seconds" type="number" min="1" max="86400" step="1" required value="<?= e($settings['login_window_seconds'] ?? '180') ?>">
    </div>
    <div data-field>
      <label for="login_lock_seconds"><?= e(t('login_lock_seconds')) ?></label>
      <input id="login_lock_seconds" name="login_lock_seconds" type="number" min="1" max="604800" step="1" required value="<?= e($settings['login_lock_seconds'] ?? '20') ?>">
    </div>
    <button type="submit"><?= e(t('save')) ?></button>
  </fieldset>
</form>
<form method="post" action="<?= e(base_path()) ?>/admin/settings?lang=<?= e(current_locale()) ?>">
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
  <fieldset>
    <legend><?= e(t('captcha')) ?></legend>
    <div data-field>
      <label for="captcha_provider"><?= e(t('captcha_provider')) ?></label>
      <select id="captcha_provider" name="captcha_provider">
        <option value="" <?= ($settings['captcha_provider'] ?? '') === '' ? 'selected' : '' ?>>none</option>
        <?php foreach (($captcha_providers ?? []) as $val => $label): ?>
          <option value="<?= e($val) ?>" <?= ($settings['captcha_provider'] ?? '') === $val ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div id="captcha-fields" data-captcha-fields-url="<?= e(base_path()) ?>/admin/settings/captcha-fields?lang=<?= e(current_locale()) ?>">
      <?php include __DIR__ . '/_captcha_fields.php'; ?>
    </div>
    <?php $captchaProviderActive = trim((string) ($settings['captcha_provider'] ?? '')) !== ''; ?>
    <input type="hidden" name="login_captcha_enabled" value="0">
    <div data-field>
      <label><input type="checkbox" role="switch" id="login_captcha_enabled" name="login_captcha_enabled" value="1" <?= ($captchaProviderActive && \Pluxleaf\Services\Settings::bool((string) ($settings['login_captcha_enabled'] ?? '0'))) ? 'checked' : '' ?> <?= $captchaProviderActive ? '' : 'disabled' ?>> <?= e(t('login_captcha_enabled')) ?></label>
    </div>
  </fieldset>
  <button type="submit"><?= e(t('save')) ?></button>
</form>

<form method="post" action="<?= e(base_path()) ?>/admin/password?lang=<?= e(current_locale()) ?>" class="section-block">
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
  <input type="text" name="username" autocomplete="username" value="<?= e($admin['username'] ?? 'admin') ?>" hidden>
  <fieldset id="password">
    <legend><?= e(t('change_password')) ?></legend>
    <?php if (!empty($password_error)): ?>
      <p role="alert" data-variant="danger"><?= e($password_error) ?></p>
    <?php endif; ?>
    <div data-field>
      <label for="current_password"><?= e(t('current_password')) ?></label>
      <input id="current_password" name="current_password" type="password" required autocomplete="current-password">
    </div>
    <div data-field>
      <label for="new_password"><?= e(t('new_password')) ?></label>
      <input id="new_password" name="new_password" type="password" required minlength="6" autocomplete="new-password">
    </div>
    <div data-field>
      <label for="confirm_password"><?= e(t('confirm_password')) ?></label>
      <input id="confirm_password" name="confirm_password" type="password" required minlength="6" autocomplete="new-password">
    </div>
    <button type="submit"><?= e(t('save')) ?></button>
  </fieldset>
</form>
    </div>
  </ot-tabs>
