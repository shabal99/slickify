<?php
$msg = flash();
$me = current_user();
$navToken ??= null;
$here = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$nav = $navToken ? [
    '/a/' . $navToken . '/share'   => 'Share',
    '/a/' . $navToken . '/stories' => 'My stories',
    '/a/' . $navToken . '/family'  => 'Family',
] : [];
// Today's questions, Tell a story and Talk all live under Share.
$sharePaths = $navToken ? ['/a/' . $navToken, '/a/' . $navToken . '/tell', '/a/' . $navToken . '/talk'] : [];
$active = in_array($here, $sharePaths, true) ? '/a/' . $navToken . '/share' : $here;
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= e($title ?? 'Slickify') ?> · Slickify</title>
<link rel="manifest" href="/manifest.json">
<meta name="theme-color" content="#7a3e2b">
<link rel="icon" type="image/svg+xml" href="/assets/icons/favicon.svg">
<link rel="icon" type="image/png" sizes="32x32" href="/assets/icons/favicon-32.png">
<link rel="preload" href="/assets/fonts/fraunces-latin-600-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="apple-touch-icon" href="/assets/icons/apple-touch-icon.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Slickify">
<link rel="stylesheet" href="<?= e(asset('assets/app.css')) ?>">
</head>
<body class="teller">
<header class="site-header">
  <div class="wrap header-row">
    <?= render_partial('logo') ?>
    <div class="header-right">
      <?php if (isset($st['name'], $st['timezone']) && $navToken): ?><span class="greeting"><?= e(greeting($st)) ?></span><?php endif; ?>
      <?php if ($me): ?><nav><a href="/dashboard">Dashboard</a></nav><?php endif; ?>
    </div>
  </div>
</header>
<main class="wrap narrow">
  <?php if ($nav): ?>
    <nav class="tabs" aria-label="Your pages">
      <?php foreach ($nav as $href => $label): ?>
        <a href="<?= e($href) ?>"<?= $active === $href ? ' class="active" aria-current="page"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
  <?php endif; ?>
  <?php if ($msg): ?><div class="flash"><?= e($msg) ?></div><?php endif; ?>
  <?= $content ?>
  <p class="muted small teller-foot"><a href="/safety">Is my story safe?</a> · <a href="/privacy">Privacy</a> · <a href="/terms">Terms</a></p>
</main>
<script src="<?= e(asset('assets/app.js')) ?>"></script>
</body>
</html>
