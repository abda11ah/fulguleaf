<?php
$footerHtml = $footer_html ?? '';
$switchPath = $currentPath ?? '/';
$currentQuery = $currentQuery ?? [];
?>
<footer class="site-footer">
  <div class="container">
    <?php if ($footerHtml !== ''): ?>
      <div class="site-footer-extra"><?= rich_text_display($footerHtml) ?></div>
    <?php endif; ?>
    <div class="hstack justify-between footer-inner">
      <div class="hstack footer-left">
        <p class="text-light">&copy; <?= date('Y') ?> <?= e($site_title ?? '') ?></p>
        <form method="get" action="<?= e(url($switchPath)) ?>" class="hstack">
          <label class="unstyled language-picker">
            <span class="visually-hidden"><?= e(t('locale_language')) ?></span>
            <select id="language-select" name="lang" data-language-switch aria-label="<?= e(t('select_language')) ?>">
              <?php foreach ((available_locales() ?? []) as $code): ?>
                <option value="<?= e(langSwitchUrl($switchPath, $currentQuery, $code)) ?>" data-locale="<?= e($code) ?>"<?= $code === current_locale() ? ' selected' : '' ?>><?= e(locale_label($code)) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
        </form>
      </div>
      <nav class="hstack" aria-label="Footer navigation">
        <?php foreach (($menu_items ?? []) as $menuItem): ?>
          <a href="<?= e((string) ($menuItem['url'] ?? '')) ?>"><?= e(t((string) ($menuItem['title_key'] ?? ''))) ?></a>
        <?php endforeach; ?>
        <a href="<?= e(route('admin_login', [], ['lang' => current_locale()])) ?>" mu-disabled><?= e(t('admin')) ?></a>
      </nav>
    </div>
  </div>
</footer>
