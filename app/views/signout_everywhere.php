<section class="card narrow">
  <?php if ($done): ?>
    <h1>Every device is signed out</h1>
    <p>Anyone who had your stories open is now locked out. To get back in yourself, open any Slickify email and use its link to sign in.</p>
    <p><strong>Next, change your email password</strong> and turn on two-step verification if you can. Slickify sign-in links go to your email, so your email is the key to your stories.</p>
  <?php else: ?>
    <h1>Sign out every device?</h1>
    <p>This ends every place your stories are signed in<?= $desc ? ', including <strong>' . e($desc) . '</strong>' : '' ?>. Your stories stay exactly as they are.</p>
    <form method="post">
      <?= csrf_field() ?>
      <button class="btn">Sign out every device</button>
    </form>
  <?php endif; ?>
</section>
