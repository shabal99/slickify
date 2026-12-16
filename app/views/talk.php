<?php
$name = $st['companion_name'] ?: 'Ellie';
$minutesLeft = (int) floor($left / 60);
?>
<section class="card talk" data-talk data-base="<?= e($base) ?>" data-name="<?= e($name) ?>">
  <h1>Talk with <?= e($name) ?> <span class="beta">Beta</span></h1>
  <p class="lede"><?= e($name) ?> is a friendly companion who loves hearing about your life. Just talk. The stories you tell are saved to My stories for your family.</p>

  <?php if ($left < 60): ?>
    <p class="notice">That's all the talking time for today. Come back tomorrow.</p>
  <?php else: ?>
    <div class="talk-voice" data-voice-panel>
      <button type="button" class="btn big talk-start" data-talk-start>Start talking</button>
      <button type="button" class="btn secondary big" data-talk-end hidden>End conversation</button>
      <p class="talk-status" data-talk-status aria-live="polite">You have about <?= $minutesLeft ?> minutes today. You'll be asked to allow the microphone.</p>
      <div class="talk-captions" data-talk-captions hidden></div>
      <audio data-talk-audio autoplay></audio>
    </div>

    <details class="talk-text-switch">
      <summary>Prefer to type?</summary>
      <div class="talk-text" data-text-panel>
        <div class="talk-captions" data-text-log></div>
        <form data-text-form class="talk-text-form">
          <textarea name="message" rows="3" placeholder="Type here" required></textarea>
          <div class="button-row">
            <button class="btn" data-text-send>Send</button>
            <button type="button" class="btn secondary" data-text-start>Start a typed conversation</button>
            <button type="button" class="btn secondary" data-text-end hidden>End conversation</button>
          </div>
        </form>
      </div>
    </details>
  <?php endif; ?>

  <p class="muted small">Talking with an AI, not a person. Conversations are private and encrypted, and nothing is shared until it's saved as a story you can edit or delete in My stories. Say "don't save that" anytime. In an emergency, call 911.</p>
</section>

<?php if ($recent): ?>
<section class="card">
  <h2>Recent conversations</h2>
  <ul class="plain">
    <?php foreach ($recent as $c): ?>
      <li><?= e(date('M j', strtotime($c['started_at'] . ' UTC'))) ?> · <?= max(1, (int) round($c['seconds'] / 60)) ?> min ·
        <?php if ($c['processed_at'] === null): ?>saving your stories…<?php else: ?><?= (int) $c['stories_saved'] ?> <?= (int) $c['stories_saved'] === 1 ? 'story' : 'stories' ?> saved<?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
  <p><a href="/a/<?= e($navToken) ?>/stories">See them in My stories</a></p>
</section>
<?php endif; ?>

<details class="card">
  <summary><strong>Change <?= e($name) ?>'s name or voice</strong></summary>
  <form method="post" action="<?= e($base) ?>/settings" class="stack">
    <?= csrf_field() ?>
    <label>Name
      <input name="companion_name" maxlength="40" value="<?= e($name) ?>">
    </label>
    <label>Voice
      <select name="companion_voice">
        <?php foreach (Companion::VOICES as $key => $label): ?>
          <option value="<?= e($key) ?>"<?= $st['companion_voice'] === $key ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <button class="btn">Save</button>
  </form>
</details>
