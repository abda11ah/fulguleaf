<main class="container downloads-page">
  <h2><?= e(t('downloads')) ?></h2>
  <?php if (!$downloads): ?>
    <p class="text-light"><?= e(t('no_downloads')) ?></p>
  <?php else: ?>
    <div class="row card-grid">
      <?php foreach ($downloads as $download): ?>
        <article class="card col-4 download-card">
          <h3><?= e($download['title']) ?></h3>
          <?php if (($download['description'] ?? '') !== ''): ?>
            <div class="text-light rich-text"><?= rich_text_display((string) $download['description']) ?></div>
          <?php endif; ?>
          <p class="text-light post-meta"><?= e(formatBytes((int) $download['size'])) ?> · <?= e($download['original_name']) ?></p>
          <a class="button small" href="<?= e(base_path()) ?>/downloads/<?= (int) $download['id'] ?>/file" mu-disabled><?= e(t('download')) ?></a>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>
