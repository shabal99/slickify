<p style="margin:0 0 16px;">Hi <?= e($first) ?>,</p>
<?php if (!empty($celebrate)): ?>
  <p style="margin:0 0 20px;padding:12px 16px;background:#fbeee6;border-radius:8px;color:#7a3e2b;font-weight:bold;"><?= e($celebrate) ?></p>
<?php endif; ?>
<?php if ($gentle): ?>
  <p style="margin:0 0 20px;">Just one today, and a sentence or two is plenty:</p>
  <p style="margin:0 0 <?= question_prompts($questions[0]) ? '6' : '24' ?>px;font-size:21px;font-weight:bold;"><?= e($questions[0]['text']) ?></p>
  <?php if ($ideas = question_prompts($questions[0])): ?><p style="margin:0 0 24px;font-size:15px;color:#6b5b52;">Ideas: <?= e(implode(' ', $ideas)) ?></p><?php endif; ?>
  <p style="margin:0 0 20px;">Just reply to this email with your answer.</p>
<?php else: ?>
  <p style="margin:0 0 20px;">Today's questions are about <strong><?= e($eraPhrase) ?></strong>. Pick one, or more if you're in the mood.</p>
  <?php foreach (array_values($questions) as $i => $qq): ?>
    <p style="margin:0 0 <?= question_prompts($qq) ? '4' : '18' ?>px;"><span style="color:#7a3e2b;font-weight:bold;"><?= $i + 1 ?>.</span> <?= e($qq['text']) ?></p>
    <?php if ($ideas = question_prompts($qq)): ?><p style="margin:0 0 18px;padding-left:18px;font-size:15px;color:#6b5b52;">Ideas: <?= e(implode(' ', $ideas)) ?></p><?php endif; ?>
  <?php endforeach; ?>
<?php endif; ?>
<p style="margin:28px 0 8px;"><strong>Two ways to answer:</strong></p>
<p style="margin:0 0 8px;">1. <strong>Reply to this email.</strong> <?= $gentle ? 'A sentence or two is plenty.' : 'Start your answer with the question\'s number so we know which one it\'s for.' ?></p>
<p style="margin:0 0 16px;">2. <strong>Tap the button</strong> to type your answer or record your voice.</p>
<p style="margin:0 0 16px;"><a href="<?= e($link) ?>" style="display:inline-block;background:#7a3e2b;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:8px;font-family:Arial,sans-serif;font-size:16px;">Answer online or record</a></p>
<p style="margin:0 0 8px;font-size:16px;">Want help writing it up? Tap the button, then open <strong>My stories</strong> and choose <strong>Help me write this up</strong>. You'll see a tidied version and a fuller version of your story, and you decide which to use.</p>
<p style="margin:24px 0 0;font-size:16px;">Something else on your mind? <a href="<?= e($link) ?>/tell" style="color:#7a3e2b;">Tell any story you like</a>.</p>
<p style="margin:28px 0 0;font-size:13px;font-family:Arial,sans-serif;color:#8a7f78;">Reply to this email to answer. Too many emails? <a href="<?= e($pauseLink) ?>" style="color:#8a7f78;">Get fewer, or take a break</a>.</p>
