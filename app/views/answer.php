<?php
$first = first_name($st['name']);
$catLabel = ['fact' => 'A quick one', 'story' => 'A story', 'view' => 'Your view'];
?>
<h1>Hi <?= e($first) ?></h1>
<p class="lede">Pick whichever question sparks a memory. Write as much or as little as you like, or press record and just talk.</p>

<?php foreach ($questions as $pos => $qq): $qid = (int) $qq['id']; $done = $answered[$qid] ?? 0; ?>
  <section class="card question<?= $done ? ' done' : '' ?>" id="q<?= $qid ?>">
    <p class="meta"><?= e($catLabel[$qq['category']]) ?><?= $done ? ' · Answered, thank you' : '' ?></p>
    <h2><?= e($qq['text']) ?></h2>
    <?php if ($ideas = question_prompts($qq)): ?>
      <details class="ideas">
        <summary>Need ideas?</summary>
        <ul>
          <?php foreach ($ideas as $idea): ?><li><?= e($idea) ?></li><?php endforeach; ?>
        </ul>
      </details>
    <?php endif; ?>

    <details<?= $done ? '' : ' open' ?>>
      <summary><?= $done ? 'Add more to this answer' : 'Answer this one' ?></summary>
      <form method="post" action="/a/<?= e($send['token']) ?>/answer" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="question_id" value="<?= $qid ?>">
        <label class="sr-only" for="t<?= $qid ?>">Your answer</label>
        <textarea id="t<?= $qid ?>" name="text" rows="6" placeholder="Start typing here..."></textarea>
        <label class="file">Add a photo (optional) <input type="file" name="photo" accept="image/*"></label>
        <button class="btn">Save my answer</button>
      </form>

      <div class="recorder" id="r<?= $qid ?>" data-url="/a/<?= e($send['token']) ?>/voice" data-question="<?= $qid ?>">
        <p class="or">or</p>
        <button type="button" class="btn record">&#9679; Record my answer</button>
        <p class="rec-status" aria-live="polite"></p>
      </div>
    </details>
  </section>
<?php endforeach; ?>

<div class="two-col even">
  <section class="card centre">
    <p>In the mood for more?</p>
    <form method="post" action="/a/<?= e($send['token']) ?>/more"><?= csrf_field() ?><button class="btn secondary">Give me more questions</button></form>
  </section>
  <section class="card centre">
    <p>Something else on your mind?</p>
    <a class="btn secondary" href="/a/<?= e($send['token']) ?>/tell">Tell any story</a>
  </section>
</div>

<?= render_partial('install_card') ?>
