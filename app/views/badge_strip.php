<?php
// Streak line and the latest badges. $st, $streak, $earned, $link
$recent = array_slice(array_reverse($earned, true), 0, 6, true);
$unit = $streak['unit'];
?>
<div class="badge-strip">
  <?php if ($streak['current'] > 0): ?><span class="muted small"><?= (int) $streak['current'] ?> <?= $unit ?> in a row · best <?= (int) max($streak['best'], $streak['current']) ?></span><?php endif; ?>
  <?php foreach ($recent as $code => $when): $b = Achievements::BADGES[$code] ?? null; if (!$b) { continue; } ?>
    <span title="<?= e($b[0]) ?>"><?= render_partial('badge', ['icon' => $b[3], 'earned' => true, 'small' => true]) ?></span>
  <?php endforeach; ?>
  <a class="small" href="<?= e($link) ?>"><?= $earned ? count($earned) . ' badges' : 'See badges' ?></a>
</div>
