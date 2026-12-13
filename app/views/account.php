<h1>Account and family</h1>

<div class="two-col even">
  <section class="card">
    <h2>You</h2>
    <form method="post" action="/account">
      <?= csrf_field() ?>
      <label>Name <input name="name" value="<?= e($user['name']) ?>" maxlength="190"></label>
      <p class="muted"><?= e($user['email']) ?></p>
      <label class="check"><input type="checkbox" name="wants_digest" value="1"<?= $user['wants_digest'] ? ' checked' : '' ?>> Send me a weekly email with new stories</label>
      <button class="btn">Save</button>
    </form>
  </section>

  <section class="card">
    <h2>Family</h2>
    <p class="muted">Family members can read every story, react, comment and suggest questions.</p>
    <ul class="plain members">
      <?php foreach ($members as $m): ?>
        <li>
          <span><?= e($m['name'] ?: $m['email']) ?> <small class="muted"><?= e($m['email']) ?> · <?= $m['role'] === 'owner' ? 'Owner' : 'Family' ?></small></span>
          <?php if ($user['role'] === 'owner' && $m['role'] === 'family'): ?>
            <form method="post" action="/account/members/<?= (int) $m['id'] ?>/remove" class="inline"><?= csrf_field() ?><button class="link danger">Remove</button></form>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php if ($user['role'] === 'owner'): ?>
      <h3>Invite someone</h3>
      <form method="post" action="/account/invite">
        <?= csrf_field() ?>
        <div class="row">
          <label>Name <input name="name" required maxlength="190"></label>
          <label>Email <input name="email" type="email" required></label>
        </div>
        <button class="btn secondary">Send invite</button>
      </form>
    <?php endif; ?>
  </section>
</div>
