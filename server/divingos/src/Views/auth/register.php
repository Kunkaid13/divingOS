<div class="container-narrow">
  <div class="card">
    <h1 class="mt-0">Create your account</h1>
    <?php if (!empty($error)): ?>
      <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>
    <form method="post" action="<?= e(app_url('register')) ?>">
      <?= csrf_field() ?>
      <div class="form-group">
        <label for="name">Name</label>
        <input type="text" id="name" name="name" value="<?= e($old['name'] ?? '') ?>" required>
      </div>
      <div class="form-group">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="<?= e($old['email'] ?? '') ?>" required>
      </div>
      <div class="form-group">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" required minlength="8">
        <div class="help-text">At least 8 characters.</div>
      </div>
      <button type="submit" class="btn btn-primary btn-block">Create account</button>
    </form>
    <p class="muted" style="margin-top: var(--space-3);">Already have an account? <a href="<?= e(app_url('login')) ?>">Log in</a></p>
  </div>
</div>
