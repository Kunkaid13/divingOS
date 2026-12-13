<div class="container-narrow">
  <div class="card text-center">
    <h1 class="mt-0">Check your email</h1>
    <p>We've sent a verification link to your email address. Click it to activate your account, then log in.</p>
    <?php if (\DivingOS\Core\Support\Config::get('services.mail.driver', 'log') !== 'smtp'): ?>
      <p class="muted">(Dev mode: no real email was sent — check <code>storage/logs/mail.log</code> instead.)</p>
    <?php endif; ?>
    <a href="<?= e(app_url('login')) ?>" class="btn btn-primary">Go to login</a>
  </div>
</div>
