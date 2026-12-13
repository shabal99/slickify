<?php
// Writing help for one of the storyteller's own stories. Needs: $a (answer row), $base (route prefix), $edit (edit page URL).
if ($a['added_by'] || $a['transcript_status'] === 'pending' || trim((string) $a['text_raw']) === '') {
    return;
}
$using = $a['version_used'];
$hasVersions = $a['ai_polished'] || $a['ai_enhanced'];
$versions = [
    'polished' => ['Tidied', 'Your words, with spelling, punctuation and paragraphs cleaned up.', $a['ai_polished']],
    'enhanced' => ['Fuller', 'Short notes turned into full sentences. Nothing added that you didn\'t say.', $a['ai_enhanced']],
];
?>
<div class="story-help">
  <?php if (in_array($using, ['polished', 'enhanced'], true)): ?>
    <div class="muted small">Using the <?= $using === 'polished' ? 'tidied' : 'fuller' ?> version.
      <form method="post" action="<?= e($base) ?>/use" class="inline"><?= csrf_field() ?><input type="hidden" name="version" value="original"><button class="link">Switch back to my original</button></form>
    </div>
  <?php endif; ?>

  <?php if (!$hasVersions): ?>
    <form method="post" action="<?= e($base) ?>/help" class="inline" data-busy="Writing it up, this takes a few seconds...">
      <?= csrf_field() ?><button class="btn small secondary">Help me write this up</button>
    </form>
  <?php else: ?>
    <details<?= $using === 'original' || $using === 'edited' ? ' open' : '' ?>>
      <summary>Help with this story</summary>
      <p class="muted small">Two versions to look at. Nothing changes unless you choose one, and your original is always kept.</p>
      <?php foreach ($versions as $key => [$label, $note, $text]): if (!$text) continue; ?>
        <div class="version<?= $using === $key ? ' in-use' : '' ?>">
          <p class="version-label"><strong><?= e($label) ?></strong> <span class="muted small"><?= e($note) ?></span></p>
          <div class="story-text"><?= Protect::html($text, 'teller') ?></div>
          <div class="story-actions">
            <?php if ($using === $key): ?>
              <span class="muted small">In use</span>
            <?php else: ?>
              <form method="post" action="<?= e($base) ?>/use" class="inline"><?= csrf_field() ?><input type="hidden" name="version" value="<?= e($key) ?>"><button class="btn small">Use this</button></form>
            <?php endif; ?>
            <a href="<?= e($edit) ?>?from=<?= e($key) ?>">Edit this first</a>
          </div>
        </div>
      <?php endforeach; ?>
      <form method="post" action="<?= e($base) ?>/help" class="inline" data-busy="Writing it up again...">
        <?= csrf_field() ?><button class="link small">Try again</button>
      </form>
    </details>
  <?php endif; ?>
</div>
