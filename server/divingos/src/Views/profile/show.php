<div class="container-narrow">
  <div class="card">
    <h1 class="mt-0">Profile &amp; settings</h1>
    <?php if (!empty($error)): ?>
      <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if (($_GET['saved'] ?? '') === '1'): ?>
      <div class="alert alert-success">Saved.</div>
    <?php endif; ?>
    <form method="post" action="<?= e(app_url('profile')) ?>">
      <?= csrf_field() ?>
      <div class="form-group">
        <label for="name">Name</label>
        <input type="text" id="name" name="name" value="<?= e($user['name']) ?>" required>
      </div>
      <div class="form-group">
        <label>Email</label>
        <input type="text" value="<?= e($user['email']) ?>" disabled>
        <div class="help-text">Email changes aren't supported yet.</div>
      </div>
      <div class="form-group">
        <label for="timezone">Time zone</label>
        <select id="timezone" name="timezone">
          <?php foreach ($timezones as $tz): ?>
            <option value="<?= e($tz) ?>" <?= $user['timezone'] === $tz ? 'selected' : '' ?>><?= e($tz) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="measurement_system">Units</label>
        <select id="measurement_system" name="measurement_system">
          <option value="metric" <?= $user['measurement_system'] === 'metric' ? 'selected' : '' ?>>Metric (m, °C, bar)</option>
          <option value="imperial" <?= $user['measurement_system'] === 'imperial' ? 'selected' : '' ?>>Imperial (ft, °F, psi)</option>
        </select>
      </div>
      <div class="form-group">
        <label for="currency">Currency</label>
        <select id="currency" name="currency">
          <?php foreach ($currencies as $currency): ?>
            <option value="<?= e($currency) ?>" <?= $user['currency'] === $currency ? 'selected' : '' ?>><?= e($currency) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="locale">Language</label>
        <select id="locale" name="locale">
          <option value="en" <?= $user['locale'] === 'en' ? 'selected' : '' ?>>English</option>
        </select>
      </div>
      <button type="submit" class="btn btn-primary">Save changes</button>
    </form>
  </div>
</div>
