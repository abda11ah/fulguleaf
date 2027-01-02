<?php
/**
 * Recursive admin category tree. Expects $treeNodes (nested categories with
 * articles/pages leaves) and optionally $uncategorisedPages.
 */
$__treeOrigin = '/admin/categories?' . http_build_query(array_filter([
    'q' => $q ?? '',
    'limit' => $limit ?? 20,
    'lang' => current_locale(),
], static fn ($v): bool => $v !== '' && $v !== null), '', '&', PHP_QUERY_RFC3986);
$treeIcons = [
    'folder' => '<svg class="tree-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>',
    'article' => '<svg class="tree-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M7 3h7l4 4v14H7z"/><path d="M14 3v5h5"/><path d="M10 13h5M10 17h5"/></svg>',
    'page' => '<svg class="tree-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="6" y="3" width="12" height="18" rx="2"/><path d="M9 8h6M9 12h6"/></svg>',
    'chevron' => '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg>',
    'add' => '<svg class="tree-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>',
    'edit' => '<svg class="tree-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17 3a2.8 2.8 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/></svg>',
    'delete' => '<svg class="tree-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/></svg>',
];
$renderLeaf = static function (array $leaf, string $type) use ($treeIcons, $__treeOrigin): void {
    $matched = !empty($leaf['matched']);
    $section = $type === 'article' ? 'articles' : 'pages';
    $leafId = (int) $leaf['id'];
    $deleteTitle = $type === 'article' ? t('delete_article_confirm') : t('delete_page_confirm');
    ?>
<li draggable="true" data-type="<?= e($type) ?>" data-id="<?= $leafId ?>" class="tree-leaf<?= $matched ? ' tree-match' : '' ?>">
  <div class="node-label">
    <span class="tree-toggle-spacer"></span>
    <?= $treeIcons[$type] ?>
    <span class="node-name"><?= e($leaf['title']) ?></span>
    <span class="badge outline"><?= e(t($type === 'article' ? 'tree_article' : 'tree_page')) ?></span>
    <span class="node-actions hstack">
      <a href="<?= e(base_path()) ?>/admin/<?= $section ?>/<?= $leafId ?>/edit?lang=<?= e(current_locale()) ?>&amp;origin=<?= e(rawurlencode($__treeOrigin)) ?>" title="<?= e(t('edit')) ?>" aria-label="<?= e(t('edit')) ?>"><?= $treeIcons['edit'] ?></a>
      <form id="<?= $section ?>-delete-form-<?= $leafId ?>" method="post" action="<?= e(base_path()) ?>/admin/<?= $section ?>/<?= $leafId ?>/delete?lang=<?= e(current_locale()) ?>" style="display:inline">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <button type="button" class="small outline" data-variant="danger" data-delete-trigger="<?= $section ?>-delete-form-<?= $leafId ?>" data-delete-title="<?= e($deleteTitle) ?>" data-delete-message="" title="<?= e(t('delete')) ?>" aria-label="<?= e(t('delete')) ?>"><?= $treeIcons['delete'] ?></button>
      </form>
    </span>
  </div>
</li>
    <?php
};
$renderNodes = static function (array $nodes) use (&$renderNodes, $treeIcons, $renderLeaf, $__treeOrigin): void {
    foreach ($nodes as $node) {
        $id = (int) $node['id'];
        $children = $node['children'] ?? [];
        $articles = $node['articles'] ?? [];
        $pages = $node['pages'] ?? [];
        $hasChildren = $children !== [] || $articles !== [] || $pages !== [];
        $direct = count($children) + count($articles) + count($pages);
        $matched = !empty($node['matched']);
        ?>
<li draggable="true" data-type="category" data-id="<?= $id ?>" class="tree-category<?= $matched ? ' tree-match' : '' ?>">
  <div class="node-label">
    <?php if ($hasChildren): ?>
      <button type="button" class="tree-toggle" data-tree-toggle aria-expanded="true" aria-label="<?= e(t('tree_toggle')) ?>"><?= $treeIcons['chevron'] ?></button>
    <?php else: ?>
      <span class="tree-toggle-spacer"></span>
    <?php endif; ?>
    <?= $treeIcons['folder'] ?>
    <span class="node-name"><?= e($node['name']) ?></span>
    <?php if ($direct > 0): ?>
      <span class="badge outline"><?= (int) $direct ?></span>
    <?php endif; ?>
    <span class="node-actions hstack">
      <button type="button" class="tree-action-icon" data-tree-create="<?= $id ?>" data-tree-create-name="<?= e($node['name']) ?>" title="<?= e(t('create_here')) ?>" aria-label="<?= e(t('create_here')) ?>"><?= $treeIcons['add'] ?></button>
      <a href="<?= e(base_path()) ?>/admin/categories/<?= $id ?>/edit?lang=<?= e(current_locale()) ?>&amp;origin=<?= e(rawurlencode($__treeOrigin)) ?>" title="<?= e(t('edit')) ?>" aria-label="<?= e(t('edit')) ?>"><?= $treeIcons['edit'] ?></a>
      <form id="category-delete-form-<?= $id ?>" method="post" action="<?= e(base_path()) ?>/admin/categories/<?= $id ?>/delete?lang=<?= e(current_locale()) ?>" style="display:inline">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <button type="button" class="small outline" data-variant="danger" data-delete-trigger="category-delete-form-<?= $id ?>" title="<?= e(t('delete')) ?>" aria-label="<?= e(t('delete')) ?>"><?= $treeIcons['delete'] ?></button>
      </form>
    </span>
  </div>
  <ul>
    <?php $renderNodes($children); ?>
    <?php foreach ($articles as $leaf): $renderLeaf($leaf, 'article'); endforeach; ?>
    <?php foreach ($pages as $leaf): $renderLeaf($leaf, 'page'); endforeach; ?>
  </ul>
</li>
        <?php
    }
};
?>
<ul id="cat-tree" class="cat-tree" data-lang="<?= e(current_locale()) ?>"
    data-label-toggle="<?= e(t('tree_toggle')) ?>"
    data-origin-path="<?= e($__treeOrigin) ?>" data-msg-move-failed="<?= e(t('tree_move_failed')) ?>">
  <?php $renderNodes($treeNodes ?? []); ?>
</ul>
<?php if (!empty($uncategorisedPages)): ?>
  <h3><?= e(t('uncategorised_pages')) ?></h3>
  <ul class="cat-tree cat-tree-uncategorised">
    <?php foreach ($uncategorisedPages as $leaf): $renderLeaf($leaf, 'page'); endforeach; ?>
  </ul>
<?php endif; ?>
