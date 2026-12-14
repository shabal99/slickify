<section class="card">
  <h1>Protect a detail</h1>
  <p>Some things, like a maiden name, a first pet's name or an account number, are also used to answer common security questions. Protect them and they're stored encrypted, and other people see <span class="private-chip">private detail</span> instead.</p>

  <?php if ($a['question']): ?><p class="muted"><?= e($a['question']) ?></p><?php endif; ?>
  <div class="story-text protect-source" data-protect-source><?= Protect::html($a['text_raw'], 'teller') ?></div>

  <form method="post" action="<?= e($base) ?>/protect" class="protect-form">
    <?= csrf_field() ?>
    <label>Words to protect
      <input name="words" id="protect-words" required maxlength="500" placeholder="Select words in the story above, or type them exactly">
      <small>Tip: highlight the words in the story and they'll appear here.</small>
    </label>
    <fieldset class="choice">
      <legend>Who can see it?</legend>
      <label class="check"><input type="radio" name="visibility" value="only_me" checked> Only me</label>
      <label class="check"><input type="radio" name="visibility" value="family"> Me and my family, in the app</label>
    </fieldset>
    <p class="muted small">Either way, protected details are never sent to the AI and never appear in emails.</p>
    <button class="btn">Protect these words</button>
    <a class="btn secondary" href="<?= e($back) ?>">Done</a>
  </form>
</section>

<?php if ($details): ?>
<section class="card">
  <h2>Protected in this story</h2>
  <ul class="plain protected-list">
    <?php foreach ($details as $d): ?>
      <li>
        <span class="protected"><?= e($d['value']) ?></span>
        <span class="actions">
          <form method="post" action="<?= e($base) ?>/protect/<?= (int) $d['id'] ?>/visibility" class="inline">
            <?= csrf_field() ?>
            <input type="hidden" name="visibility" value="<?= $d['visibility'] === 'family' ? 'only_me' : 'family' ?>">
            <span class="muted small"><?= $d['visibility'] === 'family' ? 'You and family' : 'Only you' ?></span>
            <button class="link small"><?= $d['visibility'] === 'family' ? 'Make it only me' : 'Let family see it' ?></button>
          </form>
          <form method="post" action="<?= e($base) ?>/protect/<?= (int) $d['id'] ?>/remove" class="inline">
            <?= csrf_field() ?><button class="link small danger" data-confirm="Stop protecting this? It will show as normal text in your story again.">Unprotect</button>
          </form>
        </span>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
