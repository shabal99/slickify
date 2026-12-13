<?php
$msg = flash();
$me = current_user();
$navToken ??= null;
$here = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$nav = $navToken ? [
    '/a/' . $navToken           => "Today's questions",
    '/a/' . $navToken . '/tell' => 'Tell a story',
    '/a/' . $navToken . '/stories' => 'My stories',
    '/a/' . $navToken . '/family'  => 'Family',
] : [];
?>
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
  <div class="wrap header-row">
    <span class="logo">Slickify</span>
    <?php if ($me): ?><nav><a href="/dashboard">Dashboard</a></nav><?php endif; ?>
  </div>
</header>
<main class="wrap narrow">
  <?php if ($nav): ?>
    <nav class="tabs" aria-label="Your pages">
      <?php foreach ($nav as $href => $label): ?>
        <a href="<?= e($href) ?>"<?= $here === $href ? ' class="active" aria-current="page"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
  <?php endif; ?>
  <?php if ($msg): ?><div class="flash"><?= e($msg) ?></div><?php endif; ?>
  <?= $content ?>
</main>
<script src="/assets/app.js"></script>
</body>
</html>
