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
    <p class="muted">Family members can read, react, comment, suggest questions and add stories for the storytellers they can see.</p>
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
        <?php if ($storytellers): ?>
          <fieldset class="choice">
            <legend>Whose stories can they see?</legend>
            <?php foreach ($storytellers as $s): ?>
              <label class="check"><input type="checkbox" name="storytellers[]" value="<?= (int) $s['id'] ?>" checked> <?= e($s['name']) ?></label>
            <?php endforeach; ?>
          </fieldset>
        <?php endif; ?>
        <button class="btn secondary">Send invite</button>
      </form>
    <?php endif; ?>
  </section>
</div>

<?php
$family = array_values(array_filter($members, fn ($m) => $m['role'] === 'family'));
if ($user['role'] === 'owner' && $family && count($storytellers) > 0):
?>
<section class="card" id="access">
  <h2>Who sees whose stories</h2>
  <p class="muted">Everyone sees everyone unless you change it here. Each storyteller can also remove people from their own stories.</p>
  <form method="post" action="/account/access">
    <?= csrf_field() ?>
    <div class="table-wrap">
      <table class="access-grid">
        <thead>
          <tr><th scope="col">Family member</th>
            <?php foreach ($storytellers as $s): ?><th scope="col"><?= e(first_name($s['name'])) ?></th><?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($family as $m): ?>
            <tr>
              <th scope="row"><?= e($m['name'] ?: $m['email']) ?></th>
              <?php foreach ($storytellers as $s): ?>
                <td><input type="checkbox" name="access[<?= (int) $m['id'] ?>][<?= (int) $s['id'] ?>]" value="1"
                  aria-label="<?= e(($m['name'] ?: $m['email']) . ' can see ' . $s['name']) ?>"<?= !empty($access[$m['id']][$s['id']]) ? ' checked' : '' ?>></td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <button class="btn">Save access</button>
  </form>
</section>
<?php endif; ?>

<?= $devicesCard ?? '' ?>

<?php $mine = Achievements::earnedByUser((int) $user['id']); ?>
<section class="card" id="badges">
  <h2>Your helper badges</h2>
  <p class="muted small">Earned by helping storytellers tell their stories.</p>
  <div class="badge-grid">
    <?php foreach (Achievements::FAMILY_BADGES as $code => [$name, $how, , $icon]): $got = isset($mine[$code]); ?>
      <div class="badge-card<?= $got ? '' : ' locked' ?>">
        <?= render_partial('badge', ['icon' => $icon, 'earned' => $got]) ?>
        <div><strong><?= e($name) ?></strong><span class="how"><?= e($how) ?></span></div>
      </div>
    <?php endforeach; ?>
  </div>
</section>
