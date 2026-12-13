<?php $accountUrl = function_exists('get_edit_profile_url') ? get_edit_profile_url() : null; ?>
<div class="stack">
  <div class="page-head">
    <div><h1><?= icon('user') ?> Profile &amp; Settings</h1><p class="page-sub">Manage your account</p></div>
  </div>

  <div class="layout-sidebar">
  <aside class="card stack-sm text-center">
    <span class="avatar avatar-lg" style="margin:var(--space-2) auto var(--space-3);"><?= e(initials($user['name'])) ?></span>
    <strong style="font-size:1.1rem;"><?= e($user['name']) ?></strong>
    <span class="muted" style="font-size:.85rem;"><?= $latestCert ? e(trim(($latestCert['agency'] ? $latestCert['agency'] . ' ' : '') . $latestCert['name'])) : 'No certification logged yet' ?></span>
    <span class="muted" style="font-size:.8rem;"><?= (int) $diveCount ?> dive<?= $diveCount === 1 ? '' : 's' ?> logged</span>
    <nav class="side-menu" style="text-align:left;margin-top:var(--space-3);" aria-label="Account">
      <a href="<?= e(app_url('profile')) ?>" class="active"><span><?= icon('user') ?> Profile &amp; preferences</span></a>
      <?php if ($accountUrl): ?><a href="<?= e($accountUrl) ?>"><span><?= icon('lock') ?> Email &amp; password</span></a><?php endif; ?>
      <?php if (module_on('certifications')): ?><a href="<?= e(app_url('certifications')) ?>"><span><?= icon('award') ?> Certifications</span></a><?php endif; ?>
      <?php if (module_on('social.friends')): ?><a href="<?= e(app_url('friends')) ?>"><span><?= icon('users') ?> Friends</span></a><?php endif; ?>
    </nav>
  </aside>

  <div class="card">
    <h2 class="section-label">Profile information</h2>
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
        <div class="help-text"><?= $accountUrl ? 'Change your email under <a href="' . e($accountUrl) . '">Email &amp; password</a>.' : "Email changes aren't supported yet." ?></div>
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
</div>
