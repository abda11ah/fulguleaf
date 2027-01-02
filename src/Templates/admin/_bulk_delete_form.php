<?php $isCategoryBulk = ($bulkEntity ?? '') === 'categories'; ?>
<form id="bulk-delete-form" method="post" action="<?= e(base_path()) ?>/admin/bulk-delete?lang=<?= e(current_locale()) ?>" class="hstack table-bulk-actions" data-bulk-delete data-selected-label="<?= e(t('selected_items')) ?>">
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
  <input type="hidden" name="entity" value="<?= e($bulkEntity ?? '') ?>">
  <button type="submit" class="small outline" data-variant="danger" data-bulk-delete-button hidden disabled><?= e(t('delete_selected')) ?></button>
  <output data-table-selected aria-live="polite"></output>
</form>
<dialog id="bulk-delete-dialog" closedby="any">
  <form method="dialog">
    <header>
      <h3><?= e($isCategoryBulk ? t('delete_categories_cascade_confirm') : t('delete_selected')) ?></h3>
      <?php if (!$isCategoryBulk): ?>
        <p><?= e(t('delete_selected_confirm')) ?></p>
      <?php endif; ?>
    </header>
    <?php if ($isCategoryBulk): ?>
      <div>
        <p><?= e(t('delete_categories_cascade_details')) ?></p>
      </div>
    <?php endif; ?>
    <footer>
      <button type="button" commandfor="bulk-delete-dialog" command="close" class="outline"><?= e(t('cancel')) ?></button>
      <button type="submit" value="confirm" data-variant="danger"><?= e(t('delete_selected')) ?></button>
    </footer>
  </form>
</dialog>
