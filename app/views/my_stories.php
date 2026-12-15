<h1>My stories</h1>
<p class="lede"><?= count($answers) ?> so far. Your story is <strong><?= (int) $overall ?>%</strong> told.</p>
<progress class="bar" value="<?= (int) $overall ?>" max="100"></progress>
<?= badge_strip($st, '/a/' . $navToken . '/badges') ?>
<p class="button-row"><?php if ($answers): ?><a class="btn secondary" href="/a/<?= e($navToken) ?>/book">See my book draft</a> <?php endif; ?><a class="btn secondary" href="/a/<?= e($navToken) ?>/about">About you</a></p>

<?php if (!$answers): ?>
  <div class="card centre">
    <p>Nothing here yet. Answer one of <a href="/a/<?= e($navToken) ?>">today's questions</a>, or <a href="/a/<?= e($navToken) ?>/tell">tell any story you like</a>.</p>
  </div>
<?php endif; ?>

<?php foreach ($answers as $a): $aid = (int) $a['id']; ?>
  <article class="card answer" id="answer-<?= $aid ?>">
    <p class="meta">
      <?= e($a['era'] ? Eras::label($a['era']) : 'Unsorted') ?>
      · <?= e(date('M j, Y', strtotime($a['created_at'] . ' UTC'))) ?>
      <?php if ($a['added_by_name']): ?> · Added by <?= e(first_name($a['added_by_name'])) ?><?php endif; ?>
      <?php if (in_array($a['version_used'], ['polished', 'enhanced'], true)): ?> · Tidied with Slickify<?php elseif ($a['edited_at']): ?> · Edited<?php endif; ?>
    </p>
    <?php if ($a['question']): ?><h3><?= e($a['question']) ?></h3><?php endif; ?>
    <?php foreach ($media[$aid] ?? [] as $m): ?>
      <?php if ($m['kind'] === 'audio'): ?>
        <audio controls preload="none" src="/media/<?= (int) $m['id'] ?>"></audio>
      <?php elseif ($m['kind'] === 'image'): ?>
        <img class="photo" src="/media/<?= (int) $m['id'] ?>" alt="Photo shared with this story" loading="lazy">
      <?php endif; ?>
    <?php endforeach; ?>
    <?php if ($a['transcript_status'] === 'pending'): ?><p class="muted">Turning your recording into text...</p><?php endif; ?>
    <?php if ($a['text_raw']): ?><div class="story-text protect-source"><?= Protect::html($a['text_raw'], 'teller') ?></div><?php endif; ?>
    <?= render_partial('story_help', ['a' => $a, 'base' => '/a/' . $navToken . '/stories/' . $aid, 'edit' => '/a/' . $navToken . '/stories/' . $aid . '/edit']) ?>
    <div class="story-actions">
      <?php if (!$a['added_by'] && $a['transcript_status'] !== 'pending'): ?>
        <a href="/a/<?= e($navToken) ?>/stories/<?= $aid ?>/edit">Edit</a>
      <?php endif; ?>
      <a href="/a/<?= e($navToken) ?>/stories/<?= $aid ?>/protect">Protect a detail</a>
      <form method="post" action="/a/<?= e($navToken) ?>/stories/<?= $aid ?>/delete" class="inline">
        <?= csrf_field() ?><button class="link danger" data-confirm="Delete this story? This can't be undone.">Delete</button>
      </form>
    </div>
  </article>
<?php endforeach; ?>
