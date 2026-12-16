<?php
$isOwner = $user['role'] === 'owner';
$first = first_name($st['name']);
$catLabel = ['fact' => 'Fact', 'story' => 'Story', 'view' => 'View on life'];
?>
<div class="page-head">
  <div>
    <h1><?= e($st['name']) ?></h1>
    <p class="muted">Born <?= (int) $st['birth_year'] ?> · <?= $st['status'] === 'paused' ? 'Paused' : 'Questions ' . e(str_replace('_', ' ', $st['frequency'])) . ' at ' . e(hour_label((int) $st['send_hour'])) ?></p>
    <?= badge_strip($st, '/storytellers/' . (int) $st['id'] . '/badges') ?>
  </div>
  <div class="actions">
    <?php if ($isOwner): ?>
      <form method="post" action="/storytellers/<?= (int) $st['id'] ?>/send-now" class="inline"><?= csrf_field() ?><button class="btn secondary">Send questions now</button></form>
      <a class="btn secondary" href="/storytellers/<?= (int) $st['id'] ?>/settings">Settings</a>
      <a class="btn secondary" href="/storytellers/<?= (int) $st['id'] ?>/about">Family details</a>
    <?php endif; ?>
    <a class="btn" href="/storytellers/<?= (int) $st['id'] ?>/tell"><?= $isSelf ? 'Tell a story' : 'Add a story' ?></a>
    <a class="btn secondary" href="/storytellers/<?= (int) $st['id'] ?>/export">Book draft</a>
  </div>
</div>

<div class="two-col">
  <aside>
    <section class="card">
      <h2><?= e($summary['text']) ?></h2>
      <p class="muted">The bars show which chapters have the most stories so far. Questions lean toward the thinner ones.</p>
      <ul class="coverage">
        <?php foreach ($coverage as $row): ?>
          <li class="<?= $filterEra === $row['era'] ? 'active' : '' ?>">
            <a href="?era=<?= e($row['era']) ?>">
              <span class="cov-label"><?= e($row['label']) ?><?php if ($row['years']): ?> <small><?= e($row['years']) ?></small><?php endif; ?></span>
              <progress class="bar" value="<?= (int) $row['percent'] ?>" max="100"></progress>
              <small><?= (int) $row['count'] ?> <?= (int) $row['count'] === 1 ? 'story' : 'stories' ?></small>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php if ($filterEra): ?><p><a href="/storytellers/<?= (int) $st['id'] ?>">Show all chapters</a></p><?php endif; ?>
    </section>

    <section class="card" id="suggest">
      <?php if ($isSelf): ?>
        <h2>Add your own question</h2>
        <p class="muted">Something you want to make sure you write about. It goes into an upcoming email.</p>
      <?php else: ?>
        <h2>Ask <?= e($first) ?> something</h2>
        <p class="muted">A question you've always wanted to ask. It goes into an upcoming email.</p>
      <?php endif; ?>
      <form method="post" action="/storytellers/<?= (int) $st['id'] ?>/questions">
        <?= csrf_field() ?>
        <label>Question <textarea name="text" rows="3" maxlength="500" required placeholder="<?= $isSelf ? 'The summer we drove to the coast' : 'How did you and Dad really meet?' ?>"></textarea></label>
        <div class="row">
          <label>Type
            <select name="category">
              <option value="story">Story</option>
              <option value="fact">Fact</option>
              <option value="view">View on life</option>
            </select>
          </label>
          <label>Time of life
            <select name="era">
              <?php foreach ($coverage as $row): ?>
                <option value="<?= e($row['era']) ?>"<?= $row['era'] === 'whole_life' ? ' selected' : '' ?>><?= e($row['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
        </div>
        <button class="btn">Add question</button>
      </form>
      <?php if ($suggested): ?>
        <h3>Coming up next</h3>
        <ul class="plain small">
          <?php foreach ($suggested as $sq): ?><li><?= e($sq['text']) ?></li><?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </aside>

  <section class="feed">
    <?php if ($pending): ?>
      <div class="card follow-ups" id="follow-ups">
        <h2>Suggested follow-ups</h2>
        <p class="muted">Questions picked up from <?= e($first) ?>'s recent stories. Edit any wording, then add it to the queue or dismiss it.</p>
        <?php foreach ($pending as $pq): ?>
          <form method="post" action="/questions/<?= (int) $pq['id'] ?>/review" class="follow-up">
            <?= csrf_field() ?>
            <?php if ($pq['source'] || $pq['source_text']): ?>
              <p class="meta">From: <?= e($pq['source'] ?: mb_strimwidth((string) $pq['source_text'], 0, 80, '...')) ?></p>
            <?php endif; ?>
            <label class="sr-only" for="fq<?= (int) $pq['id'] ?>">Question</label>
            <textarea id="fq<?= (int) $pq['id'] ?>" name="text" rows="2" maxlength="300"><?= e($pq['text']) ?></textarea>
            <div class="actions">
              <button class="btn small" name="action" value="approve">Add to queue</button>
              <button class="btn small secondary" name="action" value="dismiss">Dismiss</button>
            </div>
          </form>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php if (!$answers): ?>
      <div class="card centre">
        <h2>No stories yet</h2>
        <p><?= $filterEra ? 'Nothing from this chapter yet.' : ($isSelf ? 'Your answers will show up here as soon as you reply.' : 'Answers will show up here as soon as ' . e($first) . ' replies.') ?></p>
      </div>
    <?php endif; ?>

    <?php foreach ($answers as $a): $aid = (int) $a['id']; $hearts = array_filter($reactions[$aid] ?? [], fn ($r) => $r['kind'] === 'heart'); ?>
      <article class="card answer" id="answer-<?= $aid ?>">
        <p class="meta">
          <?= e($a['era'] ? Eras::label($a['era']) : 'Unsorted') ?>
          <?php if ($a['category']): ?> · <?= e($catLabel[$a['category']]) ?><?php elseif (!$a['question_id']): ?> · Their own story<?php endif; ?>
          · <?= e(date('M j, Y', strtotime($a['created_at'] . ' UTC'))) ?>
          · <?= e(['email' => 'by email', 'web' => 'online', 'voice' => 'voice'][$a['channel']]) ?>
          <?php if ($a['added_by_name']): ?> · Added by <?= e(first_name($a['added_by_name'])) ?><?php endif; ?>
          <?php if (in_array($a['version_used'], ['polished', 'enhanced'], true)): ?> · Tidied with Slickify<?php elseif ($a['edited_at']): ?> · Edited<?php endif; ?>
        </p>
        <?php if ($a['question']): ?><h3><?= e($a['question']) ?></h3><?php endif; ?>

        <?php if ($a['match_confidence'] < 0.5 && $a['send_id'] && $isOwner && !empty($sendQuestions[$a['send_id']])): ?>
          <form method="post" action="/answers/<?= $aid ?>/question" class="fix-match">
            <?= csrf_field() ?>
            <span>We weren't sure which question this answers.</span>
            <select name="question_id">
              <?php foreach ($sendQuestions[$a['send_id']] as $sq): ?>
                <option value="<?= (int) $sq['id'] ?>"<?= (int) $sq['id'] === (int) $a['question_id'] ? ' selected' : '' ?>><?= e(mb_strimwidth($sq['text'], 0, 70, '...')) ?></option>
              <?php endforeach; ?>
            </select>
            <button class="btn small secondary">Fix</button>
          </form>
        <?php endif; ?>

        <?php foreach ($media[$aid] ?? [] as $m): ?>
          <?php if ($m['kind'] === 'audio'): ?>
            <audio controls preload="none" src="/media/<?= (int) $m['id'] ?>"></audio>
          <?php elseif ($m['kind'] === 'image'): ?>
            <img class="photo" src="/media/<?= (int) $m['id'] ?>" alt="Photo shared with this story" loading="lazy">
          <?php endif; ?>
        <?php endforeach; ?>

        <?php if ($a['transcript_status'] === 'pending'): ?>
          <p class="muted">Transcribing the recording...</p>
        <?php elseif ($a['transcript_status'] === 'failed' && !$a['text_raw']): ?>
          <p class="muted">The recording is saved. A written version isn't available yet.</p>
        <?php endif; ?>
        <?php if ($a['text_raw']): ?><div class="story-text"><?= Protect::html($a['text_raw'], $isSelf ? 'teller' : 'family') ?></div><?php endif; ?>

        <?php if ($isSelf): ?>
          <?= render_partial('story_help', ['a' => $a, 'base' => '/answers/' . $aid, 'edit' => '/answers/' . $aid . '/edit']) ?>
          <div class="story-actions">
            <?php if (!$a['added_by'] && $a['transcript_status'] !== 'pending'): ?><a href="/answers/<?= $aid ?>/edit">Edit</a><?php endif; ?>
            <a href="/answers/<?= $aid ?>/protect">Protect a detail</a>
            <form method="post" action="/answers/<?= $aid ?>/delete" class="inline"><?= csrf_field() ?><button class="link danger" data-confirm="Delete this story? This can't be undone.">Delete</button></form>
          </div>
        <?php endif; ?>
        <div class="reactions">
          <form method="post" action="/answers/<?= $aid ?>/react" class="inline">
            <?= csrf_field() ?><input type="hidden" name="kind" value="heart">
            <button class="link heart">&#9829; <?= count($hearts) ?: '' ?></button>
          </form>
          <?php foreach ($reactions[$aid] ?? [] as $r): if ($r['kind'] !== 'comment') continue; ?>
            <p class="comment"><strong><?= e(first_name($r['user_name'])) ?>:</strong> <?= e($r['body']) ?></p>
          <?php endforeach; ?>
          <form method="post" action="/answers/<?= $aid ?>/react" class="comment-form">
            <?= csrf_field() ?><input type="hidden" name="kind" value="comment">
            <input name="body" maxlength="2000" placeholder="Add a comment, or your own memory of this" required>
            <button class="btn small secondary">Post</button>
          </form>
        </div>
      </article>
    <?php endforeach; ?>
  </section>
</div>
