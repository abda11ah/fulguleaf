<dialog id="single-delete-dialog" closedby="any">
  <form method="dialog">
    <header>
      <h3><?= $e($deleteDialogTitle ?? $t('delete_confirm')) ?></h3>
      <p><?= $e($deleteDialogMessage ?? $t('delete_confirm_details')) ?></p>
    </header>
    <footer>
      <button type="button" commandfor="single-delete-dialog" command="close" class="outline"><?= $e($t('cancel')) ?></button>
      <button type="submit" value="confirm" data-variant="danger"><?= $e($t('delete')) ?></button>
    </footer>
  </form>
</dialog>
