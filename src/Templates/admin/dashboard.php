<h2><?= e(t('dashboard')) ?></h2>
<?php
$dashIcons = [
    'categories' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>',
    'articles' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M7 3h7l4 4v14H7z"/><path d="M14 3v5h5"/><path d="M10 13h5M10 17h5"/></svg>',
    'pages' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="6" y="3" width="12" height="18" rx="2"/><path d="M9 8h6M9 12h6"/></svg>',
    'downloads' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 3v12"/><path d="M7 11l5 5 5-5"/><path d="M4 21h16"/></svg>',
    'translations' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3c2.5 2.6 3.8 5.7 3.8 9S14.5 18.4 12 21c-2.5-2.6-3.8-5.7-3.8-9S9.5 5.6 12 3z"/></svg>',
    'settings' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.87l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06A1.7 1.7 0 0 0 15 19.4a1.7 1.7 0 0 0-1 1.55V21a2 2 0 1 1-4 0v-.09A1.7 1.7 0 0 0 9 19.4a1.7 1.7 0 0 0-1.87.34l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.7 1.7 0 0 0 4.6 15a1.7 1.7 0 0 0-1.55-1H3a2 2 0 1 1 0-4h.09A1.7 1.7 0 0 0 4.6 9a1.7 1.7 0 0 0-.34-1.87l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.7 1.7 0 0 0 9 4.6a1.7 1.7 0 0 0 1-1.55V3a2 2 0 1 1 4 0v.09a1.7 1.7 0 0 0 1 1.51 1.7 1.7 0 0 0 1.87-.34l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.7 1.7 0 0 0 19.4 9c.24.6.86 1 1.51 1H21a2 2 0 1 1 0 4h-.09c-.65 0-1.27.4-1.51 1z"/></svg>',
];
$dashLinks = [
    ['manage_categories', '/admin/categories', $dashIcons['categories']],
    ['manage_articles', '/admin/articles', $dashIcons['articles']],
    ['manage_pages', '/admin/pages', $dashIcons['pages']],
    ['manage_downloads', '/admin/downloads', $dashIcons['downloads']],
    ['manage_translations', '/admin/translations', $dashIcons['translations']],
    ['settings', '/admin/settings', $dashIcons['settings']],
];
?>
<div class="dashboard-grid">
  <article class="card dashboard-card">
    <h3><?= e(t('content')) ?></h3>
    <dl class="dashboard-lines">
      <div><dt><?= e(t('number_of_categories')) ?></dt><dd><?= (int) $counts['categories'] ?></dd></div>
      <div><dt><?= e(t('number_of_articles')) ?></dt><dd><?= (int) $counts['articles'] ?></dd></div>
      <div><dt><?= e(t('number_of_pages')) ?></dt><dd><?= (int) $counts['pages'] ?></dd></div>
      <div><dt><?= e(t('number_of_downloads')) ?></dt><dd><?= (int) $counts['downloads'] ?></dd></div>
      <div><dt><?= e(t('number_of_comments')) ?></dt><dd><?= (int) $counts['comments'] ?></dd></div>
    </dl>
  </article>
  <article class="card dashboard-card">
    <h3><?= e(t('system_information')) ?></h3>
    <dl class="dashboard-lines">
      <div><dt><?= e(t('php_version')) ?></dt><dd><?= e($system['php_version'] ?? PHP_VERSION) ?></dd></div>
      <div><dt><?= e(t('database_driver')) ?></dt><dd><?= e($system['db_driver'] ?? '') ?></dd></div>
      <div><dt><?= e(t('environment')) ?></dt><dd><?= e($system['env'] ?? '') ?></dd></div>
      <div><dt><?= e(t('disk_free')) ?></dt><dd><?= isset($system['disk_free']) && $system['disk_free'] !== null ? e(formatBytes((int) $system['disk_free'])) : '—' ?></dd></div>
      <div><dt><?= e(t('memory_used')) ?></dt><dd><?= e(formatBytes((int) ($system['memory_used'] ?? 0))) ?></dd></div>
      <div><dt><?= e(t('server')) ?> (<?= e($system['sapi'] ?? '') ?>)</dt><dd><?= e($system['os'] ?? '') ?></dd></div>
    </dl>
  </article>
  <?php foreach ($dashLinks as [$key, $path, $icon]): ?>
    <div class="card dashboard-card dashboard-nav-card<?= $key === 'manage_categories' ? ' dashboard-card-newline' : '' ?>">
      <a class="dashboard-nav-link" href="<?= e(base_path() . $path) ?>?lang=<?= e(current_locale()) ?>">
        <?= $icon ?>
        <h3><?= e(t($key)) ?></h3>
      </a>
    </div>
  <?php endforeach; ?>
</div>
