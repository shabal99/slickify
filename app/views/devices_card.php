<section class="card" id="devices">
  <h2>Where you're signed in</h2>
  <?php if ($devices): ?>
    <ul class="plain device-list">
      <?php foreach ($devices as $d): ?>
        <li><?= e($d['description']) ?> <span class="muted small">· last used <?= e(date('M j, Y', strtotime($d['last_seen_at'] . ' UTC'))) ?><?= $d['device_hash'] === $thisDevice ? ' · this device' : '' ?></span></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
  <p class="muted small">We email you when a new device signs in. Lost a phone, or think someone got into your email? Sign out everywhere else.</p>
  <form method="post" action="<?= e($action) ?>">
    <?= csrf_field() ?>
    <button class="btn secondary" data-confirm="Sign out every other phone, tablet and computer? You'll stay signed in here.">Sign out all other devices</button>
  </form>
</section>
