<main class="container">
  <nav class="breadcrumbs" aria-label="Breadcrumb">
    <ol class="unstyled hstack">
      <li><a class="unstyled" href="<?= e(base_path()) ?>/?lang=<?= e(current_locale()) ?>"><?= e(t('breadcrumb_home')) ?></a></li>
      <?php foreach ($breadcrumbs as $crumb): ?>
        <li aria-hidden="true">/</li>
        <li><a class="unstyled" href="<?= e(base_path()) ?>/category/<?= e($crumb['slug']) ?>?lang=<?= e(current_locale()) ?>"><?= e($crumb['name']) ?></a></li>
      <?php endforeach; ?>
    </ol>
  </nav>
  <h2><?= e($category['name']) ?></h2>
  <?php if ($children): ?>
    <section class="section-block">
      <h3><?= e(t('subcategories')) ?></h3>
      <ul class="unstyled hstack">
        <?php foreach ($children as $child): ?>
          <li><a class="badge outline" href="<?= e(base_path()) ?>/category/<?= e($child['slug']) ?>?lang=<?= e(current_locale()) ?>"><?= e($child['name']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php endif; ?>
  <?php if (!empty($pages)): ?>
    <section class="section-block">
      <h3><?= e(t('pages')) ?></h3>
      <ul class="unstyled vstack">
        <?php foreach ($pages as $pageItem): ?>
          <li><a href="<?= e(base_path()) ?>/page/<?= e($pageItem['slug']) ?>?lang=<?= e(current_locale()) ?>"><?= e($pageItem['title']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php endif; ?>
  <section class="section-block">
    <h3><?= e(t('articles')) ?></h3>
    <?php if (!$articles): ?>
      <p class="text-light"><?= e(t('no_articles')) ?></p>
    <?php else: ?>
      <div class="row card-grid">
        <?php foreach ($articles as $article): ?>
          <div class="col-4">
            <?php include __DIR__ . '/_article_card.php'; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?= renderPagination((int) $page, (int) $totalPages, $pageUrl, (string) $category['name'], (int) ($perPage ?? 10), (string) t('items_per_page'), (string) t('previous'), (string) t('next'), (string) t('pagination')) ?>
  </section>
</main>
