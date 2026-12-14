<div class="toolbar">
  <a href="<?= e($back) ?>">&larr; Back</a>
  <button type="button" class="print-btn">Print or save as PDF</button>
  <a href="?format=json">Download all data (JSON)</a>
</div>

<?php if (($protectMode ?? 'family') === 'teller'): ?>
  <p class="toolbar-note">This is your copy, so the words you protected show as normal text. If you print it or save a PDF to share, they'll be readable to whoever gets it.</p>
<?php endif; ?>

<section class="title-page">
  <h1><?= e($st['name']) ?></h1>
  <p class="subtitle">A life story, in their own words</p>
  <p class="years">Born <?= (int) $st['birth_year'] ?></p>
</section>

<?php if (!$chapters): ?>
  <p class="empty">No written answers yet. This draft fills in as stories arrive.</p>
<?php endif; ?>

<?php foreach ($chapters as $era => $items): ?>
  <section class="chapter">
    <h2><?= e(Eras::label($era)) ?></h2>
    <?php if ($y = Eras::years($era, (int) $st['birth_year'])): ?><p class="chapter-years"><?= e($y) ?></p><?php endif; ?>
    <?php foreach ($items as $a): ?>
      <article>
        <?php if ($a['question']): ?><h3><?= e($a['question']) ?></h3><?php endif; ?>
        <?php if ($a['added_by_name']): ?><p class="credit">As remembered by <?= e(first_name($a['added_by_name'])) ?></p><?php endif; ?>
        <?php foreach (preg_split("/\n\s*\n/", trim((string) $a['text_raw'])) as $para): ?>
          <p><?= Protect::html(trim($para), $protectMode ?? 'family') ?></p>
        <?php endforeach; ?>
      </article>
    <?php endforeach; ?>
  </section>
<?php endforeach; ?>
