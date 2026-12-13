<div class="page-head">
  <h1>Storytellers</h1>
  <?php if ($user['role'] === 'owner'): ?><a class="btn" href="/storytellers/new">Add a storyteller</a><?php endif; ?>
</div>

<?php if (!$storytellers): ?>
  <p>No storytellers yet. The account owner can add one.</p>
<?php endif; ?>

<?= render_partial('install_card') ?>

<div class="grid">
<?php foreach ($storytellers as $st): ?>
  <a class="card teller-card" href="/storytellers/<?= (int) $st['id'] ?>">
    <h2><?= e($st['name']) ?><?php if ((int) $st['user_id'] === (int) $user['id']): ?> <small>(you)</small><?php endif; ?></h2>
    <p class="muted">Born <?= (int) $st['birth_year'] ?> · <?= $st['status'] === 'paused' ? 'Paused' : 'Active' ?></p>
    <progress class="bar" value="<?= (int) $st['overall'] ?>" max="100"></progress>
    <p><strong><?= (int) $st['overall'] ?>%</strong> of the story told · <?= (int) $st['answer_count'] ?> answers</p>
  </a>
<?php endforeach; ?>
</div>
