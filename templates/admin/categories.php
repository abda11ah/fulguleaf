<div class="hstack justify-between">
  <h2><?= $e($t('manage_categories')) ?></h2>
  <a class="button" href="<?= $e($baseUrl) ?>/admin/categories/new?lang=<?= $e($locale) ?>"><?= $e($t('new_category')) ?></a>
</div>
<div class="hstack tree-controls">
  <form method="get" action="<?= $e($baseUrl) ?>/admin/categories" class="hstack list-search" role="search">
    <input type="hidden" name="lang" value="<?= $e($locale) ?>">
    <input type="hidden" name="limit" value="<?= (int) ($limit ?? 20) ?>">
    <input type="search" name="q" value="<?= $e($q ?? '') ?>" placeholder="<?= $e($t('search_placeholder')) ?>" aria-label="<?= $e($t('search')) ?>">
    <button type="submit" class="small"><?= $e($t('search')) ?></button>
  </form>
  <label class="hstack">
    <span><?= $e($t('tree_elements_limit')) ?></span>
    <input id="tree-limit" name="limit" type="number" data-tree-limit-select min="1" max="1000" step="1" value="<?= (int) ($limit ?? 20) ?>" aria-label="<?= $e($t('tree_elements_limit')) ?>">
  </label>
</div>
<p class="text-light"><?= $e($t('tree_drag_hint')) ?></p>
<p role="alert" data-variant="danger" id="tree-move-alert" hidden>
  <span id="tree-move-error"></span>
  <button type="button" class="small outline" id="tree-move-reload"><?= $e($t('tree_reload')) ?></button>
</p>
<?php if (empty($treeData['tree']) && empty($treeData['uncategorisedPages'])): ?>
  <p class="text-light"><?= $e($t('no_categories')) ?></p>
<?php else: ?>
  <p class="text-light"><?= $e(sprintf($t('tree_showing'), (int) ($treeData['shown'] ?? 0), (int) ($treeData['total'] ?? 0))) ?></p>
  <?php
    $treeNodes = $treeData['tree'] ?? [];
    $uncategorisedPages = $treeData['uncategorisedPages'] ?? [];
    include __DIR__ . '/_category_tree.php';
  ?>
  <dialog id="tree-create-dialog" closedby="any">
    <form method="dialog">
      <header>
        <h3><?= $e($t('create_here_prompt')) ?></h3>
        <p id="tree-create-context"></p>
      </header>
      <footer class="hstack tree-create-actions">
        <a class="button" id="tree-create-category" href="#"><?= $e($t('new_category')) ?></a>
        <a class="button" id="tree-create-page" href="#"><?= $e($t('new_page')) ?></a>
        <a class="button" id="tree-create-article" href="#"><?= $e($t('new_article')) ?></a>
        <button type="button" commandfor="tree-create-dialog" command="close" class="outline"><?= $e($t('cancel')) ?></button>
      </footer>
    </form>
  </dialog>
  <?php
    $deleteDialogTitle = $t('delete_category_cascade_confirm');
    $deleteDialogMessage = $t('delete_categories_cascade_details');
    include __DIR__ . '/_single_delete_dialog.php';
  ?>
<?php endif; ?>
