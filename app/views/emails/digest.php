<p style="margin:0 0 20px;">Hi <?= e(first_name($user['name'] ?: 'there')) ?>, here's what was shared this week.</p>
<?php foreach ($sections as $s): $first = first_name($s['st']['name']); ?>
  <h2 style="font-size:20px;margin:24px 0 4px;color:#2b2522;"><?= e($first) ?></h2>
  <p style="margin:0 0 <?= $s['badges'] ? '8' : '16' ?>px;font-size:15px;color:#8a7f78;"><?= (int) $s['count'] ?> new <?= $s['count'] === 1 ? 'answer' : 'answers' ?> · story <?= (int) $s['overall'] ?>% told</p>
  <?php if ($s['badges']): ?><p style="margin:0 0 16px;color:#7a3e2b;"><strong><?= e($first) ?> earned:</strong> <?= e(implode(', ', $s['badges'])) ?>. A comment would mean a lot.</p><?php endif; ?>
  <?php foreach ($s['highlight'] as $a): ?>
    <div style="border-left:3px solid #e5d3c2;padding:4px 0 4px 16px;margin:0 0 18px;">
      <?php if ($a['question']): ?><p style="margin:0 0 6px;font-weight:bold;"><?= e($a['question']) ?></p><?php endif; ?>
      <p style="margin:0;"><?= nl2br(e(mb_strimwidth(Protect::plain($a['text_raw']), 0, 600, '...'))) ?></p>
    </div>
  <?php endforeach; ?>
  <p style="margin:0 0 8px;"><a href="<?= e($s['link']) ?>" style="color:#7a3e2b;">Read everything and leave a comment</a></p>
<?php endforeach; ?>
