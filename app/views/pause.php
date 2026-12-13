<?php
$labels = ['daily' => 'every day', 'every_other_day' => 'every other day', 'weekly' => 'once a week'];
$paused = $st['status'] === 'paused';
?>
<section class="card form-card">
  <?php if ($paused): ?>
    <h1>Your questions are paused</h1>
    <p>No question emails will be sent until you start them again. Your stories are safe, and you can still <a href="/a/<?= e($navToken) ?>/tell">tell a story</a> any time.</p>
    <form method="post" action="/a/<?= e($navToken) ?>/pause">
      <?= csrf_field() ?>
      <button class="btn" name="action" value="resume">Start my questions again</button>
    </form>
  <?php else: ?>
    <h1>Fewer emails, or a break?</h1>
    <p>Right now your questions arrive <strong><?= e($labels[$st['frequency']] ?? 'every day') ?></strong>. Choose what suits you.</p>
    <form method="post" action="/a/<?= e($navToken) ?>/pause" class="stack">
      <?= csrf_field() ?>
      <?php if ($st['frequency'] !== 'weekly'): ?>
        <button class="btn secondary" name="action" value="weekly">Send them once a week instead</button>
      <?php endif; ?>
      <?php if ($st['frequency'] === 'daily'): ?>
        <button class="btn secondary" name="action" value="every_other_day">Every other day instead</button>
      <?php endif; ?>
      <button class="btn" name="action" value="pause">Pause all question emails</button>
    </form>
    <p class="muted small">You can change this again any time from the link at the bottom of any question email.</p>
  <?php endif; ?>
</section>
