<?php $bulkEntity = 'pages'; ?>
<div class="hstack justify-between">
  <h2><?= e(t('manage_pages')) ?></h2>
  <div class="hstack">
    <button type="button" class="outline" commandfor="special-page-dialog" command="show-modal"><?= e(t('new_special_page')) ?></button>
    <a class="button" href="<?= e(base_path()) ?>/admin/pages/new?lang=<?= e(current_locale()) ?>"><?= e(t('new_page')) ?></a>
  </div>
</div>
<dialog id="special-page-dialog" closedby="any" aria-labelledby="special-page-dialog-title">
  <header>
    <h3 id="special-page-dialog-title"><?= e(t('new_special_page')) ?></h3>
    <p><?= e(t('special_page_hint')) ?></p>
  </header>
  <div>
    <?php if (empty($specialPages)): ?>
      <p class="text-light"><?= e(t('no_special_pages')) ?></p>
    <?php else: ?>
      <ul class="unstyled vstack">
        <?php foreach ($specialPages as $specialPage): ?>
          <li class="hstack justify-between">
            <span><strong><?= e(t((string) $specialPage['title_key'])) ?></strong> <small class="text-light"><?= e((string) $specialPage['path']) ?></small></span>
            <a class="button small" href="<?= e(base_path()) ?>/admin/extensions?module=<?= e(rawurlencode((string) $specialPage['module_id'])) ?>&amp;lang=<?= e(current_locale()) ?>"><?= e(t('configure')) ?></a>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
  <footer>
    <button type="button" commandfor="special-page-dialog" command="close" class="outline"><?= e(t('cancel')) ?></button>
  </footer>
</dialog>
<form method="get" action="<?= e(base_path()) ?>/admin/pages" class="hstack list-search" role="search">
  <input type="hidden" name="lang" value="<?= e(current_locale()) ?>">
  <input type="hidden" name="per_page" value="<?= (int) ($perPage ?? 10) ?>">
  <?php if (($sort ?? '') !== ''): ?>
    <input type="hidden" name="sort" value="<?= e($sort) ?>">
    <input type="hidden" name="dir" value="<?= e(text_dir()) ?>">
  <?php endif; ?>
  <input type="search" name="q" value="<?= e($q ?? '') ?>" placeholder="<?= e(t('search_placeholder')) ?>" aria-label="<?= e(t('search')) ?>">
  <button type="submit" class="small"><?= e(t('search')) ?></button>
</form>
<?php if (!$items && empty($specialPages)): ?>
  <p class="text-light"><?= e(t('no_pages')) ?></p>
<?php else: ?>
<?php include __DIR__ . '/_bulk_delete_form.php'; ?>
<div class="table">
<table data-admin-table>
  <thead><tr>
    <th scope="col"><input type="checkbox" data-table-select-all aria-label="<?= e(t('select_all')) ?>"></th>
    <?php $sortKey = 'title'; $sortLabel = t('title'); include __DIR__ . '/_sort_header.php'; ?>
    <?php $sortKey = 'slug'; $sortLabel = t('slug'); include __DIR__ . '/_sort_header.php'; ?>
    <?php $sortKey = 'category_name'; $sortLabel = t('category'); include __DIR__ . '/_sort_header.php'; ?>
    <?php $sortKey = 'in_menu'; $sortLabel = t('in_menu'); include __DIR__ . '/_sort_header.php'; ?>
    <th><?= e(t('actions')) ?></th>
  </tr></thead>
  <tbody>
  <?php foreach (($specialPages ?? []) as $specialPage): ?>
    <tr data-special-page="<?= e((string) $specialPage['module_id']) ?>">
      <td></td>
      <td><?= e(t((string) $specialPage['title_key'])) ?></td>
      <td><?= e((string) $specialPage['path']) ?></td>
      <td><span class="badge outline"><?= e((string) $specialPage['module_id']) ?></span></td>
      <td><?= !empty($specialPage['in_menu']) ? e(t('yes')) : '—' ?></td>
      <td><a href="<?= e(base_path()) ?>/admin/extensions?module=<?= e(rawurlencode((string) $specialPage['module_id'])) ?>&amp;lang=<?= e(current_locale()) ?>"><?= e(t('configure')) ?></a></td>
    </tr>
  <?php endforeach; ?>
  <?php foreach ($items as $pageItem): ?>
    <tr>
      <td><input type="checkbox" data-table-select-row form="bulk-delete-form" name="ids[]" value="<?= (int) $pageItem['id'] ?>" aria-label="<?= e(t('select_row')) ?>"<?= in_array((int) $pageItem['id'], $selectedIds ?? [], true) ? ' checked' : '' ?>></td>
      <td><?= e($pageItem['title']) ?></td>
      <td><?= e($pageItem['slug']) ?></td>
      <td><?= e($pageItem['category_name'] ?? '') ?></td>
      <td><?= !empty($pageItem['in_menu']) ? e(t('yes')) : '—' ?></td>
      <td class="hstack">
        <a href="<?= e(base_path()) ?>/admin/pages/<?= (int) $pageItem['id'] ?>/edit?lang=<?= e(current_locale()) ?>"><?= e(t('edit')) ?></a>
        <form id="page-delete-form-<?= (int) $pageItem['id'] ?>" method="post" action="<?= e(base_path()) ?>/admin/pages/<?= (int) $pageItem['id'] ?>/delete?lang=<?= e(current_locale()) ?>" style="display:inline">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
          <button type="button" class="small outline" data-variant="danger" data-delete-trigger="page-delete-form-<?= (int) $pageItem['id'] ?>"><?= e(t('delete')) ?></button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?= renderPagination((int) $page, (int) $totalPages, $pageUrl, (string) t('manage_pages'), (int) ($perPage ?? 10), (string) t('items_per_page'), (string) t('previous'), (string) t('next'), (string) t('pagination')) ?>
<?php
  $deleteDialogTitle = t('delete_page_confirm');
  $deleteDialogMessage = t('delete_confirm_details');
  include __DIR__ . '/_single_delete_dialog.php';
?>
<?php endif; ?>
