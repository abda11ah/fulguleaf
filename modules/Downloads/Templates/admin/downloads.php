<?php $bulkEntity = 'downloads'; ?>
<div class="hstack justify-between">
  <h2><?= e(t('manage_downloads')) ?></h2>
  <a class="button" href="<?= e(base_path()) ?>/admin/downloads/new?lang=<?= e(current_locale()) ?>"><?= e(t('new_download')) ?></a>
</div>
<form method="get" action="<?= e(base_path()) ?>/admin/downloads" class="hstack list-search" role="search">
  <input type="hidden" name="lang" value="<?= e(current_locale()) ?>">
  <input type="hidden" name="per_page" value="<?= (int) ($perPage ?? 10) ?>">
  <?php if (($sort ?? '') !== ''): ?>
    <input type="hidden" name="sort" value="<?= e($sort) ?>">
    <input type="hidden" name="dir" value="<?= e(text_dir()) ?>">
  <?php endif; ?>
  <input type="search" name="q" value="<?= e($q ?? '') ?>" placeholder="<?= e(t('search_placeholder')) ?>" aria-label="<?= e(t('search')) ?>">
  <button type="submit" class="small"><?= e(t('search')) ?></button>
</form>
<?php if (!$items): ?>
  <p class="text-light"><?= e(t('no_downloads')) ?></p>
<?php else: ?>
<?php include partial_file('_bulk_delete_form.php'); ?>
<div class="table">
<table data-admin-table>
  <thead><tr>
    <th scope="col"><input type="checkbox" data-table-select-all aria-label="<?= e(t('select_all')) ?>"></th>
    <?php $sortKey = 'title'; $sortLabel = t('title'); include partial_file('_sort_header.php'); ?>
    <?php $sortKey = 'file'; $sortLabel = t('file'); include partial_file('_sort_header.php'); ?>
    <?php $sortKey = 'size'; $sortLabel = t('size'); include partial_file('_sort_header.php'); ?>
    <th><?= e(t('actions')) ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($items as $download): ?>
    <tr>
      <td><input type="checkbox" data-table-select-row form="bulk-delete-form" name="ids[]" value="<?= (int) $download['id'] ?>" aria-label="<?= e(t('select_row')) ?>"<?= in_array((int) $download['id'], $selectedIds ?? [], true) ? ' checked' : '' ?>></td>
      <td><?= e($download['title']) ?></td>
      <td><?= e($download['original_name']) ?></td>
      <td><?= e(formatBytes((int) $download['size'])) ?></td>
      <td class="hstack">
        <a href="<?= e(base_path()) ?>/admin/downloads/<?= (int) $download['id'] ?>/edit?lang=<?= e(current_locale()) ?>"><?= e(t('edit')) ?></a>
        <form id="download-delete-form-<?= (int) $download['id'] ?>" method="post" action="<?= e(base_path()) ?>/admin/downloads/<?= (int) $download['id'] ?>/delete?lang=<?= e(current_locale()) ?>" style="display:inline">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
          <button type="button" class="small outline" data-variant="danger" data-delete-trigger="download-delete-form-<?= (int) $download['id'] ?>"><?= e(t('delete')) ?></button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?= renderPagination((int) $page, (int) $totalPages, $pageUrl, (string) t('manage_downloads'), (int) ($perPage ?? 10), (string) t('items_per_page'), (string) t('previous'), (string) t('next'), (string) t('pagination')) ?>
<?php
  $deleteDialogTitle = t('delete_download_confirm');
  $deleteDialogMessage = t('delete_confirm_details');
  include partial_file('_single_delete_dialog.php');
?>
<?php endif; ?>
