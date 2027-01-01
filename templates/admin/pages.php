<?php $bulkEntity = 'pages'; ?>
<div class="hstack justify-between">
  <h2><?= $e($t('manage_pages')) ?></h2>
  <a class="button" href="<?= $e($baseUrl) ?>/admin/pages/new?lang=<?= $e($locale) ?>"><?= $e($t('new_page')) ?></a>
</div>
<form method="get" action="<?= $e($baseUrl) ?>/admin/pages" class="hstack list-search" role="search">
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
  <p class="text-light"><?= $e($t('no_pages')) ?></p>
<?php else: ?>
<?php include __DIR__ . '/_bulk_delete_form.php'; ?>
<div class="table">
<table data-admin-table>
  <thead><tr>
    <th scope="col"><input type="checkbox" data-table-select-all aria-label="<?= $e($t('select_all')) ?>"></th>
    <?php $sortKey = 'title'; $sortLabel = $t('title'); include __DIR__ . '/_sort_header.php'; ?>
    <?php $sortKey = 'slug'; $sortLabel = $t('slug'); include __DIR__ . '/_sort_header.php'; ?>
    <?php $sortKey = 'category_name'; $sortLabel = $t('category'); include __DIR__ . '/_sort_header.php'; ?>
    <?php $sortKey = 'in_menu'; $sortLabel = $t('in_menu'); include __DIR__ . '/_sort_header.php'; ?>
    <th><?= $e($t('actions')) ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($items as $pageItem): ?>
    <tr>
      <td><input type="checkbox" data-table-select-row form="bulk-delete-form" name="ids[]" value="<?= (int) $pageItem['id'] ?>" aria-label="<?= $e($t('select_row')) ?>"<?= in_array((int) $pageItem['id'], $selectedIds ?? [], true) ? ' checked' : '' ?>></td>
      <td><?= $e($pageItem['title']) ?></td>
      <td><?= $e($pageItem['slug']) ?></td>
      <td><?= $e($pageItem['category_name'] ?? '') ?></td>
      <td><?= !empty($pageItem['in_menu']) ? $e($t('yes')) : '—' ?></td>
      <td class="hstack">
        <a href="<?= $e($baseUrl) ?>/admin/pages/<?= (int) $pageItem['id'] ?>/edit?lang=<?= $e($locale) ?>"><?= $e($t('edit')) ?></a>
        <form id="page-delete-form-<?= (int) $pageItem['id'] ?>" method="post" action="<?= $e($baseUrl) ?>/admin/pages/<?= (int) $pageItem['id'] ?>/delete?lang=<?= $e($locale) ?>" style="display:inline">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <button type="button" class="small outline" data-variant="danger" data-delete-trigger="page-delete-form-<?= (int) $pageItem['id'] ?>"><?= $e($t('delete')) ?></button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?= \Fulguleaf\renderPagination((int) $page, (int) $totalPages, $pageUrl, (string) $t('manage_pages'), (int) ($perPage ?? 10), (string) $t('items_per_page'), (string) $t('previous'), (string) $t('next'), (string) $t('pagination')) ?>
<?php
  $deleteDialogTitle = $t('delete_page_confirm');
  $deleteDialogMessage = $t('delete_confirm_details');
  include __DIR__ . '/_single_delete_dialog.php';
?>
<?php endif; ?>
