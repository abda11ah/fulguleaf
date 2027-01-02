<?php
$logoUrl = $logoUrl ?? '';
$headerHtml = $header_html ?? '';
?>
<header class="site-header" data-topnav>
  <div class="container hstack justify-between header-inner">
    <button type="button" data-sidebar-toggle class="outline" aria-label="<?= e(t('toggle_menu')) ?>"><?= menuToggleIcon() ?></button>
    <a class="brand hstack unstyled" href="<?= e(route('home', [], ['lang' => current_locale()])) ?>">
      <?php if ($logoUrl !== ''): ?>
        <img class="site-logo" src="<?= e($logoUrl) ?>" alt="<?= e($site_title ?? '') ?>">
      <?php else: ?>
        <span class="brand-mark" aria-hidden="true"><?= e(mb_substr((string) ($site_title ?? 'P'), 0, 1)) ?></span>
      <?php endif; ?>
      <span class="brand-name"><?= e($site_title ?? '') ?></span>
    </a>
    <nav class="site-nav" aria-label="Main navigation">
      <?php include __DIR__ . '/_top_nav.php'; ?>
    </nav>
    <form class="header-search hstack" method="get" action="<?= e(route('search')) ?>" role="search">
      <input type="hidden" name="lang" value="<?= e(current_locale()) ?>">
      <input type="search" name="q" value="<?= e($q ?? '') ?>" placeholder="<?= e(t('search_placeholder')) ?>" aria-label="<?= e(t('search')) ?>">
      <button type="submit" class="outline small"><?= e(t('search')) ?></button>
    </form>
    <?php if ($headerHtml !== ''): ?>
      <div class="container site-header-extra"><?= rich_text_display($headerHtml) ?></div>
    <?php endif; ?>
  </div>
</header>
