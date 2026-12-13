<section class="card">
  <h1>Edit your story</h1>
  <?php if ($a['question_id']): ?>
    <p class="muted">Your answer to: <?= e(one('SELECT text FROM questions WHERE id = ?', [$a['question_id']])['text'] ?? '') ?></p>
  <?php endif; ?>
  <form method="post" action="<?= e($action) ?>">
    <?= csrf_field() ?>
    <?php if (!$a['question_id']): ?>
      <label>Title (optional) <input name="title" maxlength="190" value="<?= e($a['title']) ?>"></label>
    <?php endif; ?>
    <label for="edit-text">Your story</label>
    <textarea id="edit-text" name="text" rows="12"><?= e($a['text_raw']) ?></textarea>
    <?php if (preg_match(Protect::MARKER, (string) $a['text_raw'])): ?>
      <p class="muted small">Protected details show here as [[private:…]]. Leave those in place to keep them hidden, or delete one to remove that detail.</p>
    <?php endif; ?>
    <p class="muted small">Your first version is kept safely, so nothing is lost.</p>
    <button class="btn">Save changes</button>
    <a href="<?= e($back) ?>" class="btn secondary">Cancel</a>
  </form>
</section>
