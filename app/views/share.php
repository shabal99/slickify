<?php
$first = first_name($st['name']);
$companion = $st['companion_name'] ?: 'Ellie';
?>
<section class="share-intro">
  <h1>How would you like to share today?</h1>
  <p class="lede">Pick the path that suits your mood. There's no wrong way to tell your story.</p>
  <?php if ($streakMessage): ?><p class="streak-line"><?= e($streakMessage) ?></p><?php endif; ?>
</section>

<div class="paths">
  <?php if ($companionOn): ?>
  <section class="path path-feature">
    <div class="path-head">
      <span class="path-icon"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M6 11a6 6 0 0 0 12 0M12 17v4"/></svg></span>
      <h2>Have a conversation</h2>
    </div>
    <p><?= e($companion) ?> asks about your life and follows your lead, like a good friend over coffee. You just talk, and <?= e($companion) ?> writes it all up.</p>
    <a class="btn path-btn" href="<?= e($base) ?>/talk">Start talking with <?= e($companion) ?></a>
  </section>
  <?php endif; ?>

  <section class="path">
    <div class="path-head">
      <span class="path-icon"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16v10H9l-5 4z"/></svg></span>
      <h2>Answer today's questions</h2>
    </div>
    <?php if ($today && $todayLeft): ?>
      <p><?= count($todayQuestions) === 1 ? 'One question' : ucfirst(['', 'one', 'two', 'three', 'four'][count($todayQuestions)] ?? (string) count($todayQuestions)) . ' questions' ?> about <?= e(Eras::phrase($today['era'])) ?>, starting with <em><?= e($todayLeft[0]['text']) ?></em> Answer one or all of them, in writing or out loud.</p>
      <a class="btn path-btn" href="/a/<?= e($today['token']) ?>">See today's questions</a>
      <p class="path-note">You can also reply to the email they came in.</p>
    <?php elseif ($today): ?>
      <p>You've answered all of today's questions. Lovely work! Want a few more?</p>
      <form method="post" action="<?= e($base) ?>/more"><?= csrf_field() ?><button class="btn path-btn">Send me more questions</button></form>
    <?php else: ?>
      <p>Your first questions are on their way by email. You can also ask for some now.</p>
      <form method="post" action="<?= e($base) ?>/more"><?= csrf_field() ?><button class="btn path-btn">Send me questions now</button></form>
    <?php endif; ?>
  </section>

  <section class="path">
    <div class="path-head">
      <span class="path-icon"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20l4-1 11-11-3-3L5 16z"/></svg></span>
      <h2>Tell a story of your own</h2>
    </div>
    <p>No question needed. Share whatever memory is on your mind, in writing or out loud.</p>
    <div class="path-two">
      <a class="btn secondary path-btn" href="<?= e($base) ?>/tell#story-text">Write it</a>
      <a class="btn secondary path-btn" href="<?= e($base) ?>/tell#record">Record it</a>
    </div>
  </section>
</div>

<?php if ($signedIn): ?>
<a class="story-strip" href="<?= e($base) ?>/stories">
  <span><strong>Your life story so far</strong><br><span class="muted small"><?= e(str_replace('of the book', 'of your book', $summary['text'])) ?></span></span>
  <span class="strip-link">My stories →</span>
</a>
<?php endif; ?>
