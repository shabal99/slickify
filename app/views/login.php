<section class="card form-card">
  <h1>Sign in</h1>
  <form method="post" action="/login">
    <?= csrf_field() ?>
    <label>Email <input name="email" type="email" required autocomplete="email"></label>
    <button class="btn">Email me a sign-in link</button>
  </form>
  <p class="muted">New here? <a href="/signup">Start a life story</a></p>
</section>

<section class="card form-card">
  <h2>Telling your story?</h2>
  <p class="muted">If your family set up Slickify for you, enter the email your questions arrive at and we'll send you a link.</p>
  <form method="post" action="/storyteller-signin">
    <?= csrf_field() ?>
    <label>Your email <input name="email" type="email" required autocomplete="email"></label>
    <button class="btn secondary">Email me a link</button>
  </form>
</section>
