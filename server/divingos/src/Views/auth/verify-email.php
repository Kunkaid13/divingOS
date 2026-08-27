<div class="container-narrow">
  <div class="card text-center">
    <h1 class="mt-0">Verify email</h1>
    <div class="alert <?= $status === 'success' ? 'alert-success' : 'alert-error' ?>"><?= e($message) ?></div>
    <a href="<?= e(app_url('login')) ?>" class="btn btn-primary">Go to login</a>
  </div>
</div>
