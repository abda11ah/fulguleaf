<!DOCTYPE html>
<html lang="<?= $e(str_replace('_', '-', $locale)) ?>" dir="<?= $e($dir ?? 'ltr') ?>" data-theme="<?= $e($theme) ?>">
<head>
<meta charset="utf-8">
<meta name="base-url" content="<?= $e($baseUrl ?? '') ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $e($title) ?></title>
<link rel="icon" type="image/svg+xml" href="<?= $e($baseUrl) ?>/assets/favicon.svg">
<link rel="stylesheet" href="<?= $e($baseUrl) ?>/assets/oat.min.css">
<link rel="stylesheet" href="<?= $e($baseUrl) ?>/assets/app.css">
<script src="<?= $e($baseUrl) ?>/assets/mu.min.js"></script>
<script src="<?= $e($baseUrl) ?>/assets/mu-setup.js"></script>
</head>
<body class="site-body" data-sidebar-layout data-mobile-menu="<?= $e($mobile_menu_position ?? 'right') ?>">
<?php include __DIR__ . '/_header.php'; ?>
<?php include __DIR__ . '/_sidebar.php'; ?>
<main class="site-main">
  <div id="app"><?= $content ?></div>
  <?php include __DIR__ . '/_footer.php'; ?>
</main>
<script src="<?= $e($baseUrl) ?>/assets/oat.min.js"></script>
<script src="<?= $e($baseUrl) ?>/assets/app.js"></script>
</body>
</html>
