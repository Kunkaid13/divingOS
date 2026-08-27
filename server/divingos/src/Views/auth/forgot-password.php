<div class="container-narrow">
  <div class="card">
    <h1 class="mt-0">Forgot password</h1>
    <p class="muted">Enter your email and we'll send you a reset link.</p>
    <form method="post" action="<?= e(app_url('forgot-password')) ?>">
      <?= csrf_field() ?>
      <div class="form-group">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" required>
      </div>
      <button type="submit" class="btn btn-primary btn-block">Send reset link</button>
    </form>
  </div>
</div>
