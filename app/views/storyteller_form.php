<?php
$self ??= false;
$hasSelf ??= false;
$isNew = $st === null;
$prefill = $isNew && $self ? ['name' => $user['name'] ?? '', 'email' => $user['email'] ?? ''] : [];
$v = fn (string $k, string $d = '') => e((string) ($st[$k] ?? $prefill[$k] ?? $d));
$tz = $st['timezone'] ?? config('default_timezone');
$hour = (int) ($st['send_hour'] ?? 9);
$freq = $st['frequency'] ?? 'daily';
$your = $self ? 'Your' : 'Their';
?>
<section class="card form-card">
  <?php if (!$isNew): ?>
    <h1><?= $self ? 'Your settings' : 'Settings for ' . e($st['name']) ?></h1>
  <?php elseif ($self): ?>
    <h1>Set up your life story</h1>
    <p>You'll get a short email of questions at the time you choose. Answer by replying, typing online or recording your voice.</p>
    <p class="muted">Setting this up for someone else? <a href="/storytellers/new?for=family">Add a family member instead</a>.</p>
  <?php else: ?>
    <h1>Who is telling their story?</h1>
    <p>They'll get a short email of questions at the time you choose. They don't need an account or password.</p>
    <?php if (!$hasSelf): ?><p class="muted">Telling your own story? <a href="/storytellers/new?for=self">Set it up for yourself</a>.</p><?php endif; ?>
  <?php endif; ?>

  <form method="post" action="<?= $isNew ? '/storytellers' : '/storytellers/' . (int) $st['id'] . '/settings' ?>">
    <?= csrf_field() ?>
    <?php if ($isNew): ?><input type="hidden" name="for" value="<?= $self ? 'self' : 'family' ?>"><?php endif; ?>
    <label><?= $your ?> name <input name="name" required maxlength="190" value="<?= $v('name') ?>"<?= $self ? '' : ' placeholder="e.g. Margaret Smith"' ?>></label>
    <label><?= $your ?> email <input name="email" type="email" required value="<?= $v('email') ?>">
      <?php if ($self): ?><small>Questions are sent here. Reply to them straight from your inbox.</small><?php endif; ?></label>
    <label>Year <?= $self ? 'you were' : 'they were' ?> born <input name="birth_year" type="number" min="1900" max="<?= (int) gmdate('Y') - 10 ?>" required value="<?= $v('birth_year') ?>">
      <small>Used to match questions to the right time of life.</small></label>
    <label><?= $your ?> time zone
      <select name="timezone">
        <?php foreach (DateTimeZone::listIdentifiers() as $id): ?>
          <option value="<?= e($id) ?>"<?= $id === $tz ? ' selected' : '' ?>><?= e(str_replace('_', ' ', $id)) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <div class="row">
      <label>Send at
        <select name="send_hour">
          <?php for ($h = 5; $h <= 21; $h++): ?>
            <option value="<?= $h ?>"<?= $h === $hour ? ' selected' : '' ?>><?= e(hour_label($h)) ?></option>
          <?php endfor; ?>
        </select>
      </label>
      <label>How often
        <select name="frequency">
          <option value="daily"<?= $freq === 'daily' ? ' selected' : '' ?>>Every day</option>
          <option value="every_other_day"<?= $freq === 'every_other_day' ? ' selected' : '' ?>>Every other day</option>
          <option value="weekly"<?= $freq === 'weekly' ? ' selected' : '' ?>>Once a week</option>
        </select>
      </label>
    </div>
    <?php if (!$isNew): ?>
      <label class="check"><input type="checkbox" name="status" value="paused"<?= $st['status'] === 'paused' ? ' checked' : '' ?>> Pause emails for now</label>
    <?php endif; ?>
    <button class="btn"><?= $isNew ? ($self ? 'Start my story' : 'Add storyteller') : 'Save settings' ?></button>
  </form>
</section>
