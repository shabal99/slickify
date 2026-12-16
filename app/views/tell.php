<?php
$first = first_name($st['name']);
$maxAge = Eras::age((int) $st['birth_year']);
?>
<section class="card question">
  <?php if ($self): ?>
    <h1>Tell a story</h1>
    <p class="lede">Something on your mind? Any memory, any time of life. No question needed.</p>
  <?php else: ?>
    <h1>Add a story <?= e($first) ?> told you</h1>
    <p class="lede">Heard a good one at dinner? Write it down or record it while it's fresh.</p>
  <?php endif; ?>

  <form method="post" action="<?= e($base) ?>/tell" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <label>A title (optional)
      <input name="title" maxlength="190" placeholder="The winter the river froze" data-voice-field>
    </label>
    <label><?= $self ? 'How old were you?' : 'How old was ' . e($first) . '?' ?> (optional)
      <input name="age" type="number" min="1" max="<?= (int) $maxAge ?>" inputmode="numeric" data-voice-field>
      <small>Puts the story in the right chapter. Leave it blank if it spans a lifetime.</small>
    </label>
    <label for="story-text">The story</label>
    <textarea id="story-text" name="text" rows="9" placeholder="Start typing here..."></textarea>
    <label class="file">Add a photo (optional) <input type="file" name="photo" accept="image/*"></label>
    <button class="btn">Save this story</button>
  </form>

  <div class="recorder" id="record" data-url="<?= e($base) ?>/tell/voice">
    <p class="or">or</p>
    <button type="button" class="btn record">&#9679; Record it instead</button>
    <p class="rec-status" aria-live="polite"></p>
  </div>
</section>
