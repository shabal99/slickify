<?php
$first = first_name($st['name']);
$catalogue = Achievements::catalogueFor($st);
$byCat = [];
foreach ($catalogue as $code => $b) {
    $byCat[$b[2]][$code] = $b;
}
$unit = $streak['unit'] === 'days' ? 'days' : 'emails';
?>
<h1><?= $isSelf ? 'Your badges' : e($first) . "'s badges" ?></h1>
<p class="lede"><?= count(array_intersect_key($earned, $catalogue)) ?> of <?= count($catalogue) ?> earned. Badges are never taken away.</p>

<section class="card">
  <div class="streak-box">
    <div><span class="num"><?= (int) $streak['current'] ?></span><br><span class="muted small"><?= $unit ?> in a row</span></div>
    <div><span class="num"><?= (int) max($streak['best'], $streak['current']) ?></span><br><span class="muted small">personal best</span></div>
    <p class="muted small"><?= $unit === 'days'
        ? 'Count a day by answering a question or telling any story. Miss a day and it simply starts again. Your personal best stays.'
        : 'Each email you answer adds one. Miss one and it simply starts again. Your personal best stays.' ?></p>
  </div>
</section>

<?php foreach (Achievements::CATEGORIES as $cat => $label): if (empty($byCat[$cat])) { continue; } ?>
  <h2><?= e($label) ?></h2>
  <div class="badge-grid">
    <?php foreach ($byCat[$cat] as $code => [$name, $how, , $icon]): $got = isset($earned[$code]); ?>
      <div class="badge-card<?= $got ? '' : ' locked' ?>">
        <?= render_partial('badge', ['icon' => $icon, 'earned' => $got]) ?>
        <div>
          <strong><?= e($name) ?></strong>
          <span class="how"><?= e($how) ?><?= $got ? ' · ' . e(date('M j, Y', strtotime($earned[$code] . ' UTC'))) : '' ?></span>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endforeach; ?>

<p><a class="btn secondary" href="<?= e($back) ?>">Back</a></p>
