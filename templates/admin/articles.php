<?php $bulkEntity = 'articles'; ?>
<div class="hstack justify-between">
  <h2><?= e(t('manage_articles')) ?></h2>
  <a class="button" href="<?= e(base_path()) ?>/admin/articles/new?lang=<?= e(current_locale()) ?>"><?= e(t('new_article')) ?></a>
</div>
<form method="get" action="<?= e(base_path()) ?>/admin/articles" class="hstack list-search" role="search">
  <input type="hidden" name="lang" value="<?= e(current_locale()) ?>">
  <input type="hidden" name="per_page" value="<?= (int) ($perPage ?? 10) ?>">
  <?php if (($sort ?? '') !== ''): ?>
    <input type="hidden" name="sort" value="<?= e($sort) ?>">
    <input type="hidden" name="dir" value="<?= e(text_dir()) ?>">
  <?php endif; ?>
  <input type="search" name="q" value="<?= e($q ?? '') ?>" placeholder="<?= e(t('search_placeholder')) ?>" aria-label="<?= e(t('search')) ?>">
  <button type="submit" class="small"><?= e(t('search')) ?></button>
</form>
<?php if (!$articles): ?>
  <p class="text-light"><?= e(t('no_articles')) ?></p>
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
    <?php $sortKey = 'published_at'; $sortLabel = t('published_at'); include __DIR__ . '/_sort_header.php'; ?>
    <th><?= e(t('actions')) ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($articles as $article): ?>
    <tr>
      <td><input type="checkbox" data-table-select-row form="bulk-delete-form" name="ids[]" value="<?= (int) $article['id'] ?>" aria-label="<?= e(t('select_row')) ?>"<?= in_array((int) $article['id'], $selectedIds ?? [], true) ? ' checked' : '' ?>></td>
      <td><?= e($article['title']) ?></td>
      <td><?= e($article['slug']) ?></td>
      <td><?= e($article['category_name'] ?? '') ?></td>
      <td><?= !empty($article['in_menu']) ? e(t('yes')) : '—' ?></td>
      <td><?= e(format_date($article['published_at'] ?? $article['created_at'] ?? '', current_locale())) ?></td>
      <td class="hstack">
        <a href="<?= e(base_path()) ?>/admin/articles/<?= (int) $article['id'] ?>/edit?lang=<?= e(current_locale()) ?>"><?= e(t('edit')) ?></a>
        <form id="article-delete-form-<?= (int) $article['id'] ?>" method="post" action="<?= e(base_path()) ?>/admin/articles/<?= (int) $article['id'] ?>/delete?lang=<?= e(current_locale()) ?>" style="display:inline">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
          <button type="button" class="small outline" data-variant="danger" data-delete-trigger="article-delete-form-<?= (int) $article['id'] ?>"><?= e(t('delete')) ?></button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?= renderPagination((int) $page, (int) $totalPages, $pageUrl, (string) t('manage_articles'), (int) ($perPage ?? 10), (string) t('items_per_page'), (string) t('previous'), (string) t('next'), (string) t('pagination')) ?>
<?php
  $deleteDialogTitle = t('delete_article_confirm');
  $deleteDialogMessage = t('delete_confirm_details');
  include __DIR__ . '/_single_delete_dialog.php';
?>
<?php endif; ?>
