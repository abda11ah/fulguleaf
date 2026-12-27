<?php $bulkEntity = 'categories'; ?>
<div class="hstack justify-between">
  <h2><?= $e($t('manage_categories')) ?></h2>
  <a class="button" href="/admin/categories/new?lang=<?= $e($locale) ?>"><?= $e($t('new_category')) ?></a>
</div>
<form method="get" action="/admin/categories" class="hstack list-search" role="search">
  <input type="hidden" name="lang" value="<?= $e($locale) ?>">
  <input type="hidden" name="per_page" value="<?= (int) ($perPage ?? 10) ?>">
  <?php if (($sort ?? '') !== ''): ?>
    <input type="hidden" name="sort" value="<?= $e($sort) ?>">
    <input type="hidden" name="dir" value="<?= $e($dir) ?>">
  <?php endif; ?>
  <input type="search" name="q" value="<?= $e($q ?? '') ?>" placeholder="<?= $e($t('search_placeholder')) ?>" aria-label="<?= $e($t('search')) ?>">
  <button type="submit" class="small"><?= $e($t('search')) ?></button>
</form>
<?php if (!$items): ?>
  <p class="text-light"><?= $e($t('no_categories')) ?></p>
<?php else: ?>
<?php include __DIR__ . '/_bulk_delete_form.php'; ?>
<div class="table">
<table data-admin-table>
  <thead><tr>
    <th scope="col"><input type="checkbox" data-table-select-all aria-label="<?= $e($t('select_all')) ?>"></th>
    <?php $sortKey = 'name'; $sortLabel = $t('name'); include __DIR__ . '/_sort_header.php'; ?>
    <?php $sortKey = 'slug'; $sortLabel = $t('slug'); include __DIR__ . '/_sort_header.php'; ?>
    <?php $sortKey = 'parent_name'; $sortLabel = $t('parent'); include __DIR__ . '/_sort_header.php'; ?>
    <th><?= $e($t('actions')) ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($items as $cat): ?>
    <tr>
      <td><input type="checkbox" data-table-select-row form="bulk-delete-form" name="ids[]" value="<?= (int) $cat['id'] ?>" aria-label="<?= $e($t('select_row')) ?>"<?= in_array((int) $cat['id'], $selectedIds ?? [], true) ? ' checked' : '' ?>></td>
      <td><?= $e($cat['name']) ?></td>
      <td><?= $e($cat['slug']) ?></td>
      <td><?= $e(($cat['parent_name'] ?? '') !== '' ? $cat['parent_name'] : $t('none_root')) ?></td>
      <td class="hstack">
        <a href="/admin/categories/<?= (int) $cat['id'] ?>/edit?lang=<?= $e($locale) ?>"><?= $e($t('edit')) ?></a>
        <form id="category-delete-form-<?= (int) $cat['id'] ?>" method="post" action="/admin/categories/<?= (int) $cat['id'] ?>/delete?lang=<?= $e($locale) ?>" style="display:inline">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <button type="button" class="small outline" data-variant="danger" data-delete-trigger="category-delete-form-<?= (int) $cat['id'] ?>"><?= $e($t('delete')) ?></button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?= \Fulguleaf\renderPagination((int) $page, (int) $totalPages, $pageUrl, (string) $t('manage_categories'), (int) ($perPage ?? 10), (string) $t('items_per_page')) ?>
<?php
  $deleteDialogTitle = $t('delete_category_cascade_confirm');
  $deleteDialogMessage = $t('delete_categories_cascade_details');
  include __DIR__ . '/_single_delete_dialog.php';
?>
<?php endif; ?>
