<?php
$first = first_name($st['name']);
$companion = $st['companion_name'] ?: 'Ellie';
?>
<section class="share-intro">
  <h1>How do you feel like sharing today?</h1>
  <p class="lede">Pick whatever suits your mood. There's no wrong way to tell your story.</p>
  <?php if ($streakMessage): ?><p class="streak-line"><?= e($streakMessage) ?></p><?php endif; ?>
</section>

<div class="paths">
  <?php if ($companionOn): ?>
  <section class="path path-feature">
    <div class="path-head">
      <span class="path-icon"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M6 11a6 6 0 0 0 12 0M12 17v4"/></svg></span>
      <h2>I'm up for a chat</h2>
    </div>
    <p><?= e($companion) ?> interviews you about your life, follows your lead, and writes it all up for you.</p>
    <a class="btn path-btn" href="<?= e($base) ?>/talk">Start talking with <?= e($companion) ?></a>
  </section>
  <?php endif; ?>

  <?php if ($today && $todayLeft): $q1 = $todayLeft[0]; $qBase = '/a/' . $today['token']; ?>
  <section class="path">
    <div class="path-head">
      <span class="path-icon"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h2M8 8v8M12 5v14M16 9v6M20 11v2"/></svg></span>
      <h2>Just a quick one</h2>
    </div>
    <p>Answer one question out loud in a minute or two. Today's is <em><?= e($q1['text']) ?></em></p>
    <a class="btn path-btn" href="<?= e($qBase) ?>#r<?= (int) $q1['id'] ?>">Record an answer</a>
  </section>

  <section class="path">
    <div class="path-head">
      <span class="path-icon"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20l4-1 11-11-3-3L5 16z"/></svg></span>
      <h2>I feel like writing</h2>
    </div>
    <p>Take your time with one of today's questions and write it your way.</p>
    <a class="btn secondary path-btn" href="<?= e($qBase) ?>#t<?= (int) $q1['id'] ?>">Write an answer</a>
    <p class="path-note">You can also reply to the email the questions came in.</p>
  </section>
  <?php else: ?>
  <section class="path">
    <div class="path-head">
      <span class="path-icon"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h2M8 8v8M12 5v14M16 9v6M20 11v2"/></svg></span>
      <h2>Just a quick one</h2>
    </div>
    <p><?= $today ? "You've answered all of today's questions. Lovely work! Want a few more?" : 'Your first questions are on their way by email. Want some now?' ?></p>
    <form method="post" action="<?= e($base) ?>/more"><?= csrf_field() ?><button class="btn path-btn">Send me questions now</button></form>
  </section>
  <?php endif; ?>

  <section class="path">
    <div class="path-head">
      <span class="path-icon"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h7v14H4zM13 5h7v14h-7z"/></svg></span>
      <h2>I've got a story in mind</h2>
    </div>
    <p>No question needed. Tell whatever memory is on your mind, out loud or in writing.</p>
    <div class="path-two">
      <a class="btn secondary path-btn" href="<?= e($base) ?>/tell#record">Record it</a>
      <a class="btn secondary path-btn" href="<?= e($base) ?>/tell#story-text">Write it</a>
    </div>
  </section>
</div>

<?php if ($signedIn): ?>
<a class="story-strip" href="<?= e($base) ?>/stories">
  <span><strong>Your life story so far</strong><br><span class="muted small"><?= e(str_replace('of the book', 'of your book', $summary['text'])) ?></span></span>
  <span class="strip-link">My stories →</span>
</a>
<?php endif; ?>
