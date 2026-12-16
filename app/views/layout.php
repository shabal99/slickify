<?php $me = current_user(); $msg = flash(); ?>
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
<body>
<header class="site-header">
  <div class="wrap header-row">
    <?= render_partial('logo', ['logoHref' => $me ? '/dashboard' : '/']) ?>
    <nav>
      <?php if ($me): ?>
        <?php if (!empty($me['is_storyteller'])): ?><a href="/share">Share a story</a><?php endif; ?>
        <a href="/dashboard">Storytellers</a>
        <a href="/account">Account</a>
        <form method="post" action="/logout" class="inline"><?= csrf_field() ?><button class="link">Sign out</button></form>
      <?php else: ?>
        <a href="/login">Sign in</a>
        <a class="btn small" href="/signup">Start a story</a>
      <?php endif; ?>
    </nav>
  </div>
</header>
<main class="wrap">
  <?php if ($msg): ?><div class="flash"><?= e($msg) ?></div><?php endif; ?>
  <?= $content ?>
</main>
<footer class="site-footer wrap">
  <p>Slickify · Life stories that deserve to be told. Your stories belong to your family: export them any time.</p>
  <p><a href="/safety">Is my story safe?</a> · <a href="/privacy">Privacy</a> · <a href="/terms">Terms</a> · © <?= gmdate('Y') ?> BitWide Inc.</p>
</footer>
<script src="<?= e(asset('assets/app.js')) ?>"></script>
</body>
</html>
