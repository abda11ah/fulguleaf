<main class="container">
  <h2>Error <?= e($status ?? 500) ?></h2>
  <p role="alert" data-variant="error"><?= e($message ?? 'An error occurred.') ?></p>
</main>
