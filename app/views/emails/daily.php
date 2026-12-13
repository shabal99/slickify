<p style="margin:0 0 16px;">Hi <?= e($first) ?>,</p>
<?php if ($gentle): ?>
  <p style="margin:0 0 20px;">Just one today, and a sentence or two is plenty:</p>
  <p style="margin:0 0 24px;font-size:21px;font-weight:bold;"><?= e($questions[0]['text']) ?></p>
  <p style="margin:0 0 20px;">Reply to this email with your answer.</p>
<?php else: ?>
  <p style="margin:0 0 20px;">Today's questions are about <strong><?= e($eraPhrase) ?></strong>. Pick one, or more if you're in the mood, and reply to this email. Start your answer with the question's number so we know which one it's for.</p>
  <?php foreach (array_values($questions) as $i => $qq): ?>
    <p style="margin:0 0 18px;"><span style="color:#7a3e2b;font-weight:bold;"><?= $i + 1 ?>.</span> <?= e($qq['text']) ?></p>
  <?php endforeach; ?>
<?php endif; ?>
<p style="margin:28px 0 8px;">Rather talk than type?</p>
<p style="margin:0 0 8px;"><a href="<?= e($link) ?>" style="display:inline-block;background:#7a3e2b;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:8px;font-family:Arial,sans-serif;font-size:16px;">Record or type your answer</a></p>
<p style="margin:24px 0 0;font-size:16px;">Something else on your mind? <a href="<?= e($link) ?>/tell" style="color:#7a3e2b;">Tell any story you like</a>.</p>
<p style="margin:28px 0 0;font-size:13px;font-family:Arial,sans-serif;color:#8a7f78;">Reply to this email to answer. Too many emails? <a href="<?= e($pauseLink) ?>" style="color:#8a7f78;">Get fewer, or take a break</a>.</p>
