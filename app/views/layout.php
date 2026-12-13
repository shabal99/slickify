<?php $me = current_user(); $msg = flash(); ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= e($title ?? 'Slickify') ?> · Slickify</title>
<link rel="stylesheet" href="/assets/app.css">
</head>
<body>
<header class="site-header">
  <div class="wrap header-row">
    <a class="logo" href="<?= $me ? '/dashboard' : '/' ?>">Slickify</a>
    <nav>
      <?php if ($me): ?>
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
</footer>
<script src="/assets/app.js"></script>
</body>
</html>
