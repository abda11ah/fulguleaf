<?php
$renderTree = function (array $nodes) use (&$renderTree): string {
    $html = '<ul>';
    foreach ($nodes as $node) {
        $html .= '<li><a href="' . e(base_path()) . '/category/' . e($node['slug']) . '?lang=' . e(current_locale()) . '">' . e($node['name']) . '</a>';
        if (!empty($node['children'])) {
            $html .= $renderTree($node['children']);
        }
        $html .= '</li>';
    }
    return $html . '</ul>';
};
?>
<main class="container sitemap-page">
  <h2><?= e(t('sitemap')) ?></h2>
  <p class="text-light"><a href="<?= e(base_path()) ?>/sitemap.xml" mu-disabled>XML sitemap</a></p>
  <div class="row">
    <section class="card col-4">
      <h3><?= e(t('categories')) ?></h3>
      <?= $renderTree($categories) ?>
    </section>
    <section class="card col-4">
      <h3><?= e(t('pages')) ?></h3>
      <ul class="unstyled">
        <?php foreach ($allPages as $pg): ?>
          <li><a href="<?= e(base_path()) ?>/page/<?= e($pg['slug']) ?>?lang=<?= e(current_locale()) ?>"><?= e($pg['title']) ?></a></li>
        <?php endforeach; ?>
      </ul>
      <?php if (!empty($downloads)): ?>
      <h3><?= e(t('downloads')) ?></h3>
      <ul class="unstyled">
        <?php foreach ($downloads as $dl): ?>
          <li><a href="<?= e(base_path()) ?>/downloads?lang=<?= e(current_locale()) ?>"><?= e($dl['title']) ?></a></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
    <section class="card col-4">
      <h3><?= e(t('articles')) ?></h3>
      <ul class="unstyled">
        <?php foreach ($articles as $article): ?>
          <li>
            <a href="<?= e(base_path()) ?>/article/<?= e($article['slug']) ?>?lang=<?= e(current_locale()) ?>"><?= e($article['title']) ?></a>
            <small class="text-light"><?= e(format_date($article['published_at'] ?? $article['created_at'] ?? '', current_locale())) ?></small>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>
  </div>
</main>
