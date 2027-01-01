<main class="container page-page">
  <nav class="breadcrumbs" aria-label="Breadcrumb">
    <ol class="unstyled hstack">
      <li><a class="unstyled" href="<?= $e($baseUrl) ?>/?lang=<?= $e($locale) ?>"><?= $e($t('breadcrumb_home')) ?></a></li>
      <?php foreach (($breadcrumbs ?? []) as $crumb): ?>
        <li aria-hidden="true">/</li>
        <li><a class="unstyled" href="<?= $e($baseUrl) ?>/category/<?= $e($crumb['slug']) ?>?lang=<?= $e($locale) ?>"><?= $e($crumb['name']) ?></a></li>
      <?php endforeach; ?>
      <li aria-hidden="true">/</li>
      <li aria-current="page"><strong><?= $e($page['title']) ?></strong></li>
    </ol>
  </nav>
  <article>
    <h1><?= $e($page['title']) ?></h1>
    <div class="card rich-text"><?= \Fulguleaf\rich_text_display((string) $page['body_html']) ?></div>
  </article>
</main>
