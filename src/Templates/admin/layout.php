<?php
$path = $currentPath ?? '/admin';
$tabs = [
  ['/admin', 'dashboard', true],
  ['/admin/categories', 'manage_categories', false],
  ['/admin/articles', 'manage_articles', false],
  ['/admin/pages', 'manage_pages', false],
  ['/admin/downloads', 'manage_downloads', false],
  ['/admin/translations', 'manage_translations', false],
  ['/admin/settings', 'settings', false],
];
$isActive = static function (string $href) use ($path): bool {
  if ($href === '/admin') {
    return $path === '/admin';
  }
  if ($href === '/admin/settings' && $path === '/admin/password') {
    return true;
  }
  return $path === $href || strpos($path, $href . '/') === 0;
};
$sidebar = !empty($admin);
$switchPath = $currentPath ?? '/admin';
$languageSelect = static function (string $id = '') use ($switchPath, $currentQuery): string {
  $out = '<label class="unstyled">'
    . '<span class="visually-hidden">' . e(t('locale_language')) . '</span>'
    . '<select' . ($id !== '' ? ' id="' . e($id) . '"' : '') . ' name="lang" data-language-switch aria-label="' . e(t('select_language')) . '">';
  foreach (available_locales() as $code) {
    $out .= '<option value="' . e(langSwitchUrl($switchPath, $currentQuery ?? [], $code)) . '" data-locale="' . e($code) . '"' . ($code === current_locale() ? ' selected' : '') . '>' . e(locale_label($code)) . '</option>';
  }
  return $out . '</select></label>';
};
?>
<!DOCTYPE html>
<html lang="<?= e(str_replace('_', '-', current_locale())) ?>" dir="<?= e(text_dir() ?? 'ltr') ?>"
  data-theme="<?= e($theme) ?>">
<head>
  <meta charset="utf-8">
  <meta name="base-url" content="<?= e(base_path() ?? '') ?>">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?> — Admin</title>
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <link rel="icon" type="image/svg+xml" href="<?= e(base_path()) ?>/assets/favicon.svg">
  <link rel="stylesheet" href="<?= e(base_path()) ?>/assets/oat.min.css">
  <link rel="stylesheet" href="<?= e(base_path()) ?>/assets/app.css">
  <link rel="stylesheet" href="<?= e(base_path()) ?>/assets/oat-table.min.css">
  <?php if (!empty($trix)): ?><link rel="stylesheet" href="<?= e(base_path()) ?>/assets/trix.css"><?php endif; ?>
</head>
<body
  class="admin-body"<?= $sidebar ? ' data-sidebar-layout data-mobile-menu="' . e($mobile_menu_position ?? 'right') . '"' : '' ?>>
  <header class="admin-header"<?= $sidebar ? ' data-topnav' : '' ?>>
    <div class="container">
      <div class="hstack justify-between admin-topline">
        <?php if ($sidebar): ?>
          <button type="button" data-sidebar-toggle class="outline"
            aria-label="<?= e(t('toggle_menu')) ?>"><?= menuToggleIcon() ?></button>
        <?php endif; ?>
        <a class="brand hstack unstyled"
          href="<?= e(url(!empty($admin) ? '/admin?lang=' . current_locale() : '/?lang=' . current_locale())) ?>">
          <?php if (!empty($logoUrl)): ?>
            <img class="site-logo" src="<?= e($logoUrl) ?>" alt="<?= e($site_title ?? '') ?>">
          <?php else: ?>
            <span class="brand-mark" aria-hidden="true"><?= e(mb_substr((string) ($site_title ?? ''), 0, 1)) ?></span>
          <?php endif; ?>
          <span class="brand-name"><?= e($site_title ?? '') ?></span>
        </a>
        <div class="hstack admin-tools">
          <form method="get" action="<?= e(url($switchPath)) ?>" class="hstack">
            <?= $languageSelect('language-select') ?>
          </form>
          <a class="button small outline" href="<?= e(base_path()) ?>/?lang=<?= e(current_locale()) ?>"
            target="_blank"><?= e(t('view_site')) ?></a>
          <?php if (!empty($admin)): ?>
            <form method="post" action="<?= e(base_path()) ?>/admin/logout?lang=<?= e(current_locale()) ?>"
              class="hstack">
              <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
              <button type="submit" class="small outline"><?= e(t('logout')) ?></button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </header>
  <?php if ($sidebar): ?>
    <aside data-sidebar>
      <nav aria-label="Admin menu">
        <ul>
    <?php foreach ($tabs as [$href, $labelKey, $exact]): ?>
      <li><a
        href="<?= e(base_path()) ?><?= e($href) ?>?lang=<?= e(current_locale()) ?>"<?= $isActive($href) ? ' aria-current="page"' : '' ?>><?= e(t($labelKey)) ?></a></li>
    <?php endforeach; ?>
          <li><a href="<?= e(base_path()) ?>/?lang=<?= e(current_locale()) ?>"
            target="_blank"><?= e(t('view_site')) ?></a></li>
        </ul>
      </nav>
      <footer>
        <div class="vstack">
          <form method="get" action="<?= e(url($switchPath)) ?>" class="hstack">
    <?= $languageSelect() ?>
          </form>
          <form method="post" action="<?= e(base_path()) ?>/admin/logout?lang=<?= e(current_locale()) ?>" class="hstack">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <button type="submit" class="small outline"><?= e(t('logout')) ?></button>
          </form>
        </div>
      </footer>
    </aside>
  <?php endif; ?>
  <main class="container admin-main">
    <?php if ($sidebar): ?>
      <nav class="breadcrumbs" aria-label="Breadcrumb">
        <ol class="unstyled hstack">
          <li><a class="unstyled"
            href="<?= e(url('/admin?lang=' . current_locale())) ?>"><?= e(t('dashboard')) ?></a></li>
      <?php if (($currentPath ?? '') !== '/admin'): ?>
        <li aria-hidden="true">/</li>
        <li aria-current="page"><?= e($title) ?></li>
      <?php endif; ?>
        </ol>
      </nav>
    <?php endif; ?>
    <?php foreach (($flash ?? []) as $type => $message): ?>
      <p role="alert" data-variant="<?= e($type === 'error' ? 'danger' : 'success') ?>"><?= e($message) ?></p>
    <?php endforeach; ?>
    <?= $content ?>
  </main>
  <script src="<?= e(base_path()) ?>/assets/oat.min.js"></script>
  <script src="<?= e(base_path()) ?>/assets/app.js"></script>
  <script src="<?= e(base_path()) ?>/assets/slug-autocomplete.js"></script>
  <script src="<?= e(base_path()) ?>/assets/category-tree.js"></script>
  <script src="<?= e(base_path()) ?>/assets/oat-table-admin.js"></script>
  <?php if (!empty($trix)): ?>
    <script src="<?= e(base_path()) ?>/assets/trix-custom.js"></script>
    <script src="<?= e(base_path()) ?>/assets/trix.js"></script>
  <?php endif; ?>
</body>
</html>
