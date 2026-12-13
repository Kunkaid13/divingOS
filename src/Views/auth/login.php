<div class="container-narrow">
  <div class="card">
    <h1 class="mt-0">Log in</h1>
    <?php if (!empty($error)): ?>
      <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if (!empty($unverified)): ?>
      <form method="post" action="<?= e(app_url('resend-verification')) ?>" style="margin-bottom: var(--space-3);">
        <?= csrf_field() ?>
        <input type="hidden" name="email" value="<?= e($unverifiedEmail ?? '') ?>">
        <button type="submit" class="btn btn-secondary btn-sm">Resend verification email</button>
      </form>
    <?php endif; ?>
    <?php if (($_GET['saved'] ?? '') === '1'): ?>
      <div class="alert alert-success">Password updated. Please log in.</div>
    <?php endif; ?>
    <form method="post" action="<?= e(app_url('login')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="redirect" value="<?= e($redirect ?? '') ?>">
      <div class="form-group">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" required>
      </div>
      <div class="form-group">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" required>
      </div>
      <button type="submit" class="btn btn-primary btn-block">Log in</button>
    </form>
    <p class="muted" style="margin-top: var(--space-3);">
      <a href="<?= e(app_url('forgot-password')) ?>">Forgot password?</a> &middot;
      New here? <a href="<?= e(app_url('register')) ?>">Create an account</a>
    </p>
  </div>
</div>
