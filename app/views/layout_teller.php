<?php $msg = flash(); ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= e($title ?? 'Slickify') ?> · Slickify</title>
<link rel="stylesheet" href="/assets/app.css">
</head>
<body class="teller">
<header class="site-header">
  <div class="wrap header-row"><span class="logo">Slickify</span></div>
</header>
<main class="wrap narrow">
  <?php if ($msg): ?><div class="flash"><?= e($msg) ?></div><?php endif; ?>
  <?= $content ?>
</main>
<script src="/assets/app.js"></script>
</body>
</html>
