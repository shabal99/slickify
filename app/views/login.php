<section class="card form-card">
  <h1>Sign in</h1>
  <form method="post" action="/login">
    <?= csrf_field() ?>
    <label>Email <input name="email" type="email" required autocomplete="email"></label>
    <button class="btn">Email me a sign-in link</button>
  </form>
  <p class="muted">New here? <a href="/signup">Start a life story</a></p>
</section>
