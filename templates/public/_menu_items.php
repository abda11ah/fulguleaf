<?php
/** Shared navigation items rendered into both the desktop top menu and the mobile sidebar. */
$renderMenuNodes = function (array $nodes) use (&$renderMenuNodes, $e, $locale, $baseUrl): string {
    $out = '';
    foreach ($nodes as $node) {
        $url = $baseUrl . '/category/' . $e($node['slug']) . '?lang=' . $e($locale);
        $children = $node['children'] ?? [];
        if ($children) {
            $out .= '<li class="submenu-group"><a href="' . $url . '">' . $e($node['name']) . '</a>'
                . '<details class="submenu-nested"><summary aria-label="' . $e($node['name']) . '"></summary></details>'
                . '<menu class="submenu-list">' . $renderMenuNodes($children) . '</menu></li>';
        } else {
            $out .= '<li><a href="' . $url . '">' . $e($node['name']) . '</a></li>';
        }
    }
    return $out;
};
?>
<li><a href="<?= $e($baseUrl) ?>/?lang=<?= $e($locale) ?>"><?= $e($t('home')) ?></a></li>
<?= $renderMenuNodes($tree ?? []) ?>
<?php foreach (($pages ?? []) as $page): ?>
  <li><a href="<?= $e($baseUrl) ?>/page/<?= $e($page['slug']) ?>?lang=<?= $e($locale) ?>"><?= $e($page['title']) ?></a></li>
<?php endforeach; ?>
<?php foreach (($menuArticles ?? []) as $menuArticle): ?>
  <li><a href="<?= $e($baseUrl) ?>/article/<?= $e($menuArticle['slug']) ?>?lang=<?= $e($locale) ?>"><?= $e($menuArticle['title']) ?></a></li>
<?php endforeach; ?>
<?php if (!empty($sitemap_in_menu)): ?>
  <li><a href="<?= $e($baseUrl) ?>/sitemap?lang=<?= $e($locale) ?>"><?= $e($t('sitemap')) ?></a></li>
<?php endif; ?>
<?php if (!empty($downloads_in_menu)): ?>
  <li><a href="<?= $e($baseUrl) ?>/downloads?lang=<?= $e($locale) ?>"><?= $e($t('downloads')) ?></a></li>
<?php endif; ?>
