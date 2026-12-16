<div class="page-head">
  <h1>Storytellers</h1>
  <?php if ($user['role'] === 'owner'): ?><a class="btn" href="/storytellers/new">Add a storyteller</a><?php endif; ?>
</div>

<?php if (!$storytellers): ?>
  <p>No storytellers yet. The account owner can add one.</p>
<?php endif; ?>

<?= render_partial('install_card') ?>

<div class="grid">
<?php foreach ($storytellers as $st): $mine = (int) $st['user_id'] === (int) $user['id']; ?>
  <div class="card teller-card">
    <h2><a href="/storytellers/<?= (int) $st['id'] ?>"><?= e($st['name']) ?></a><?php if ($mine): ?> <small>(you)</small><?php endif; ?></h2>
    <p class="muted">Born <?= (int) $st['birth_year'] ?> · <?= $st['status'] === 'paused' ? 'Paused' : 'Active' ?></p>
    <p><?= e($st['summary']) ?></p>
    <p class="button-row">
      <?php if ($mine): ?><a class="btn" href="/share">Share a story</a><?php endif; ?>
      <a class="btn secondary" href="/storytellers/<?= (int) $st['id'] ?>"><?= $mine ? 'See my stories' : 'See their stories' ?></a>
    </p>
  </div>
<?php endforeach; ?>
</div>
