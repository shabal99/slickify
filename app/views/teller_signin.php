<section class="card form-card centre">
  <h1>Your stories are private</h1>
  <p>To keep them safe, we'll email a sign-in link to <strong><?= e(preg_replace('/(?<=.).(?=[^@]*@)/u', '*', $st['email'])) ?></strong>.</p>
  <p class="muted">After that you'll stay signed in on this device. You only need to do this again if you don't visit for a month.</p>
  <form method="post" action="/a/<?= e($navToken) ?>/signin">
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= e($next) ?>">
    <button class="btn">Email me a sign-in link</button>
  </form>
  <p class="muted small">You can still answer <a href="/a/<?= e($navToken) ?>">today's questions</a> or <a href="/a/<?= e($navToken) ?>/tell">tell a story</a> without signing in.</p>
</section>
