<section class="card form-card">
  <h1>Start a life story</h1>
  <p>Tell your own story, or set it up for a parent, grandparent or anyone you love. You'll get a sign-in link by email, no password needed.</p>
  <form method="post" action="/signup">
    <?= csrf_field() ?>
    <fieldset class="choice">
      <legend>Who is this for?</legend>
      <label class="check"><input type="radio" name="for" value="self" required> Me. I want to tell my own story.</label>
      <label class="check"><input type="radio" name="for" value="family" required> Someone in my family.</label>
    </fieldset>
    <label>Your name <input name="name" required maxlength="190" autocomplete="name"></label>
    <label>Your email <input name="email" type="email" required autocomplete="email"></label>
    <p class="muted small">By continuing you agree to the <a href="/terms">terms</a> and <a href="/privacy">privacy policy</a>.</p>
    <button class="btn">Email me a sign-in link</button>
  </form>
  <p class="muted">Already started? <a href="/login">Sign in</a></p>
</section>
