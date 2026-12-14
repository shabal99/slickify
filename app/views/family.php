<h1>Family</h1>
<p class="lede">These people can read your stories, leave comments, suggest questions and add stories they remember about you. Only you can change or delete what you've written.</p>

<section class="card">
  <h2>Who can see your stories</h2>
  <ul class="plain members">
    <?php foreach ($members as $m): ?>
      <li>
        <span><?= e($m['name'] ?: $m['email']) ?>
          <small class="muted"><?= e($m['email']) ?><?= (int) $m['id'] === (int) ($st['user_id'] ?? 0) ? ' · You' : ($m['role'] === 'owner' ? ' · Set up this account' : '') ?></small>
        </span>
        <?php if ($m['role'] === 'family' && (int) $m['id'] !== (int) ($st['user_id'] ?? 0)): ?>
          <form method="post" action="/a/<?= e($navToken) ?>/family/<?= (int) $m['id'] ?>/remove" class="inline">
            <?= csrf_field() ?><button class="link danger" data-confirm="Remove <?= e($m['name'] ?: $m['email']) ?>? They will no longer see your stories.">Remove</button>
          </form>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
</section>

<section class="card">
  <h2>Invite someone</h2>
  <p class="muted">They'll get an email with a link to sign in. No password needed.</p>
  <form method="post" action="/a/<?= e($navToken) ?>/family/invite">
    <?= csrf_field() ?>
    <div class="row">
      <label>Name <input name="name" required maxlength="190"></label>
      <label>Email <input name="email" type="email" required></label>
    </div>
    <button class="btn">Send invitation</button>
  </form>
</section>

<?= $devicesCard ?? '' ?>
