<section class="card form-card">
  <h1>Start a life story</h1>
  <p>Set it up for a parent or grandparent. You'll get a sign-in link by email, no password needed.</p>
  <form method="post" action="/signup">
    <?= csrf_field() ?>
    <label>Your name <input name="name" required maxlength="190" autocomplete="name"></label>
    <label>Your email <input name="email" type="email" required autocomplete="email"></label>
    <button class="btn">Email me a sign-in link</button>
  </form>
  <p class="muted">Already started? <a href="/login">Sign in</a></p>
</section>
