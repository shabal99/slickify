<?php $first = first_name($st['name']); ?>
<section class="card narrow">
  <h1><?= $isSelf ? 'About you' : 'About ' . e($first) ?></h1>
  <p class="lede">These answers decide which questions make sense. Questions about children, grandchildren or a partner only go out when they apply<?= $isSelf ? ', and names help us ask about the right people.' : '.' ?></p>

  <form method="post" action="<?= e($action) ?>" class="about-form">
    <?= csrf_field() ?>
    <?php foreach (Facts::KEYS as $key => $label): $f = $facts[$key] ?? null; $ans = $f['answer'] ?? ''; ?>
      <fieldset class="choice">
        <legend><?= e($label) ?></legend>
        <label class="check"><input type="radio" name="<?= $key ?>" value="yes"<?= $ans === 'yes' ? ' checked' : '' ?>> Yes</label>
        <label class="check"><input type="radio" name="<?= $key ?>" value="no"<?= $ans === 'no' ? ' checked' : '' ?>> No</label>
        <label class="check"><input type="radio" name="<?= $key ?>" value=""<?= $ans === '' ? ' checked' : '' ?>> Not answered yet</label>
        <label class="names">First names, with ages if you like
          <input name="<?= $key ?>_names" maxlength="500" value="<?= e((string) ($f['names'] ?? '')) ?>" placeholder="<?= $key === 'partner' ? 'For example: Robert' : 'For example: Emma (12), Josh (9)' ?>">
        </label>
      </fieldset>
    <?php endforeach; ?>
    <p class="muted small">Names are stored encrypted, like stories, and only people with access to <?= $isSelf ? 'your' : e($first) . "'s" ?> stories can see them.</p>
    <button class="btn">Save</button>
    <a class="btn secondary" href="<?= e($back) ?>">Back</a>
  </form>
</section>
