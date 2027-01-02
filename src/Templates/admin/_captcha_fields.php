<?php
/** Dynamic per-provider CAPTCHA option fields (AJAX fragment). */
$captchaFields = $captcha_fields ?? [];
$captchaValues = $captcha_field_values ?? [];
$captchaSecretSet = $captcha_field_secret_set ?? [];
foreach ($captchaFields as $fieldName => $def):
    $type = (string) ($def['type'] ?? 'text');
    $labelKey = (string) ($def['label'] ?? $fieldName);
    $value = $captchaValues[$fieldName] ?? ($def['default'] ?? '');
    $inputId = 'captcha_field_' . $fieldName;
    $inputName = 'captcha_params[' . $fieldName . ']';
?>
  <div data-field>
    <label for="<?= e($inputId) ?>"><?= e(t($labelKey)) ?><?php if (!empty($def['secret'])): ?> (<?= !empty($captchaSecretSet[$fieldName]) ? e(t('secret_set')) : e(t('secret_unset')) ?>)<?php endif; ?></label>
    <?php if ($type === 'bool'): ?>
      <input type="hidden" name="<?= e($inputName) ?>" value="0">
      <label><input id="<?= e($inputId) ?>" type="checkbox" role="switch" name="<?= e($inputName) ?>" value="1" <?= \Pluxleaf\Services\Settings::bool(is_bool($value) ? ($value ? '1' : '0') : (string) $value) ? 'checked' : '' ?>> <?= e(t($labelKey)) ?></label>
    <?php elseif ($type === 'choice'): ?>
      <select id="<?= e($inputId) ?>" name="<?= e($inputName) ?>">
        <?php foreach (($def['options'] ?? []) as $optValue => $optLabelKey): ?>
          <option value="<?= e((string) $optValue) ?>" <?= (string) $value === (string) $optValue ? 'selected' : '' ?>><?= e(t((string) $optLabelKey)) ?></option>
        <?php endforeach; ?>
      </select>
    <?php elseif ($type === 'number'): ?>
      <input id="<?= e($inputId) ?>" type="number" name="<?= e($inputName) ?>" value="<?= e((string) $value) ?>"<?php if (isset($def['min'])): ?> min="<?= e((string) $def['min']) ?>"<?php endif; ?><?php if (isset($def['max'])): ?> max="<?= e((string) $def['max']) ?>"<?php endif; ?>>
    <?php elseif ($type === 'password' || !empty($def['secret'])): ?>
      <input id="<?= e($inputId) ?>" type="password" name="<?= e($inputName) ?>" autocomplete="new-password" value="">
      <span data-hint><?= e(t('secret_write_only_hint')) ?></span>
    <?php else: ?>
      <input id="<?= e($inputId) ?>" type="text" name="<?= e($inputName) ?>" value="<?= e((string) $value) ?>">
    <?php endif; ?>
    <?php if (!empty($def['hint'])): ?>
      <span data-hint><?= e(t((string) $def['hint'])) ?></span>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
