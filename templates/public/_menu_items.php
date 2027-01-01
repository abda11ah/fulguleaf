<?php
/** Shared navigation items rendered into both the desktop top menu and the mobile sidebar. */
$renderMenuNodes = function (array $nodes) use (&$renderMenuNodes): string {
    $out = '';
    foreach ($nodes as $node) {
        $url = route('category', ['slug' => $node['slug']], ['lang' => current_locale()]);
        $children = $node['children'] ?? [];
        if ($children) {
            $out .= '<li class="submenu-group"><a href="' . $url . '">' . e($node['name']) . '</a>'
                . '<details class="submenu-nested"><summary aria-label="' . e($node['name']) . '"></summary></details>'
                . '<menu class="submenu-list">' . $renderMenuNodes($children) . '</menu></li>';
        } else {
            $out .= '<li><a href="' . $url . '">' . e($node['name']) . '</a></li>';
        }
    }
    return $out;
};
?>
<li><a href="<?= e(route('home', [], ['lang' => current_locale()])) ?>"><?= e(t('home')) ?></a></li>
<?= $renderMenuNodes($tree ?? []) ?>
<?php foreach (($pages ?? []) as $page): ?>
  <li><a href="<?= e(route('page', ['slug' => $page['slug']], ['lang' => current_locale()])) ?>"><?= e($page['title']) ?></a></li>
<?php endforeach; ?>
<?php foreach (($menuArticles ?? []) as $menuArticle): ?>
  <li><a href="<?= e(route('article', ['slug' => $menuArticle['slug']], ['lang' => current_locale()])) ?>"><?= e($menuArticle['title']) ?></a></li>
<?php endforeach; ?>
<?php if (!empty($sitemap_in_menu)): ?>
  <li><a href="<?= e(route('sitemap', [], ['lang' => current_locale()])) ?>"><?= e(t('sitemap')) ?></a></li>
<?php endif; ?>
<?php if (!empty($downloads_in_menu)): ?>
  <li><a href="<?= e(route('downloads', [], ['lang' => current_locale()])) ?>"><?= e(t('downloads')) ?></a></li>
<?php endif; ?>
