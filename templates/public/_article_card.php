<?php
/** @var array<string, mixed> $article */
$coverHue = 'hue-' . ((int) ($article['id'] ?? 1) % 5);
?>
<article class="card post-card">
  <a class="post-cover <?= e($coverHue) ?>" href="<?= e(base_path()) ?>/article/<?= e($article['slug']) ?>?lang=<?= e(current_locale()) ?>" aria-hidden="true" tabindex="-1">
    <span class="post-cover-art"><?= e(mb_substr((string) $article['title'], 0, 1)) ?></span>
  </a>
  <div class="post-card-body">
    <?php if (!empty($article['category_name'])): ?>
      <p class="post-meta"><span class="badge outline"><?= e($article['category_name']) ?></span></p>
    <?php endif; ?>
    <h3 class="post-title"><a href="<?= e(base_path()) ?>/article/<?= e($article['slug']) ?>?lang=<?= e(current_locale()) ?>"><?= e($article['title']) ?></a></h3>
    <p class="text-light post-excerpt"><?= e(excerpt((string) ($article['body_html'] ?? ''), 130)) ?></p>
    <p class="post-meta text-light">
      <time datetime="<?= e(format_iso($article['published_at'] ?? $article['created_at'] ?? '')) ?>"><?= e(format_date($article['published_at'] ?? $article['created_at'] ?? '', current_locale())) ?></time>
    </p>
  </div>
</article>
