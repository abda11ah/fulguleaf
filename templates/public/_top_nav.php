<?php
$currentPath = $currentPath ?? path_without_base(parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
$tabCount = 0;
$nodeActive = function (array $node) use (&$nodeActive, $currentPath): bool {
    if ($currentPath === '/category/' . $node['slug']) {
        return true;
    }
    foreach (($node['children'] ?? []) as $child) {
        if (is_array($child) && $nodeActive($child)) {
            return true;
        }
    }
    return false;
};
$renderSubNodes = function (array $nodes) use (&$renderSubNodes): string {
    $out = '';
    foreach ($nodes as $node) {
        $url = route('category', ['slug' => $node['slug']], ['lang' => current_locale()]);
        $children = $node['children'] ?? [];
        if ($children) {
            $out .= '<li class="submenu-group"><a href="' . $url . '">' . e($node['name']) . '</a>'
                . '<details class="submenu-nested"><summary aria-label="' . e($node['name']) . '"></summary>'
                . '<menu class="submenu-list">' . $renderSubNodes($children) . '</menu>'
                . '</details></li>';
        } else {
            $out .= '<li><a href="' . $url . '">' . e($node['name']) . '</a></li>';
        }
    }
    return $out;
};
?>
<ot-tabs class="site-tabs">
  <div role="tablist">
    <?php $tabCount++; ?>
    <a role="tab" href="<?= e(route('home', [], ['lang' => current_locale()])) ?>" aria-selected="<?= $currentPath === '/' ? 'true' : 'false' ?>"><?= e(t('home')) ?></a>
    <?php foreach (($tree ?? []) as $node): ?>
      <?php $children = $node['children'] ?? []; $active = $nodeActive($node); $url = route('category', ['slug' => $node['slug']], ['lang' => current_locale()]); ?>
      <?php if ($children): ?>
        <?php $tabCount++; ?>
        <div class="nav-tab-combo">
          <a role="tab" href="<?= $url ?>" aria-selected="<?= $active ? 'true' : 'false' ?>"><?= e($node['name']) ?></a>
          <details class="nav-tab-dropdown">
            <summary aria-label="<?= e($node['name']) ?>"></summary>
            <menu class="submenu-list">
              <?= $renderSubNodes($children) ?>
            </menu>
          </details>
        </div>
      <?php else: ?>
        <?php $tabCount++; ?>
        <a role="tab" href="<?= $url ?>" aria-selected="<?= $active ? 'true' : 'false' ?>"><?= e($node['name']) ?></a>
      <?php endif; ?>
    <?php endforeach; ?>
    <?php foreach (($pages ?? []) as $page): ?>
      <?php $tabCount++; $active = $currentPath === '/page/' . $page['slug']; ?>
      <a role="tab" href="<?= e(route('page', ['slug' => $page['slug']], ['lang' => current_locale()])) ?>" aria-selected="<?= $active ? 'true' : 'false' ?>"><?= e($page['title']) ?></a>
    <?php endforeach; ?>
    <?php foreach (($menuArticles ?? []) as $menuArticle): ?>
      <?php $tabCount++; $active = $currentPath === '/article/' . $menuArticle['slug']; ?>
      <a role="tab" href="<?= e(route('article', ['slug' => $menuArticle['slug']], ['lang' => current_locale()])) ?>" aria-selected="<?= $active ? 'true' : 'false' ?>"><?= e($menuArticle['title']) ?></a>
    <?php endforeach; ?>
    <?php if (!empty($sitemap_in_menu)): ?>
      <?php $tabCount++; ?>
      <a role="tab" href="<?= e(route('sitemap', [], ['lang' => current_locale()])) ?>" aria-selected="<?= $currentPath === '/sitemap' ? 'true' : 'false' ?>"><?= e(t('sitemap')) ?></a>
    <?php endif; ?>
    <?php if (!empty($downloads_in_menu)): ?>
      <?php $tabCount++; ?>
      <a role="tab" href="<?= e(route('downloads', [], ['lang' => current_locale()])) ?>" aria-selected="<?= $currentPath === '/downloads' ? 'true' : 'false' ?>"><?= e(t('downloads')) ?></a>
    <?php endif; ?>
  </div>
  <?php for ($i = 0; $i < $tabCount; $i++): ?>
    <div role="tabpanel" class="tab-panel-placeholder" hidden></div>
  <?php endfor; ?>
</ot-tabs>
