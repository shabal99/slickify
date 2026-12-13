<?php
$v = fn (string $k, string $d = '') => e((string) ($st[$k] ?? $d));
$tz = $st['timezone'] ?? config('default_timezone');
$hour = (int) ($st['send_hour'] ?? 9);
$freq = $st['frequency'] ?? 'daily';
?>
<section class="card form-card">
  <h1><?= $st ? 'Settings for ' . e($st['name']) : 'Who is telling their story?' ?></h1>
  <?php if (!$st): ?><p>They'll get a short email of questions at the time you choose. They don't need an account or password.</p><?php endif; ?>
  <form method="post" action="<?= $st ? '/storytellers/' . (int) $st['id'] . '/settings' : '/storytellers' ?>">
    <?= csrf_field() ?>
    <label>Their name <input name="name" required maxlength="190" value="<?= $v('name') ?>" placeholder="e.g. Margaret Smith"></label>
    <label>Their email <input name="email" type="email" required value="<?= $v('email') ?>"></label>
    <label>Year they were born <input name="birth_year" type="number" min="1900" max="<?= (int) gmdate('Y') - 10 ?>" required value="<?= $v('birth_year') ?>">
      <small>Used to match questions to the right time of life.</small></label>
    <label>Their time zone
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
    <?php if ($st): ?>
      <label class="check"><input type="checkbox" name="status" value="paused"<?= $st['status'] === 'paused' ? ' checked' : '' ?>> Pause emails for now</label>
    <?php endif; ?>
    <button class="btn"><?= $st ? 'Save settings' : 'Add storyteller' ?></button>
  </form>
</section>
