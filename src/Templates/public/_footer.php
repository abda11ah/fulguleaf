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
        <?php if (!empty($sitemap_in_menu)): ?>
          <a href="<?= e(route('sitemap', [], ['lang' => current_locale()])) ?>"><?= e(t('sitemap')) ?></a>
        <?php endif; ?>
        <?php if (!empty($downloads_in_menu)): ?>
          <a href="<?= e(route('downloads', [], ['lang' => current_locale()])) ?>"><?= e(t('downloads')) ?></a>
        <?php endif; ?>
        <a href="<?= e(route('admin_login', [], ['lang' => current_locale()])) ?>" mu-disabled><?= e(t('admin')) ?></a>
      </nav>
    </div>
  </div>
</footer>
