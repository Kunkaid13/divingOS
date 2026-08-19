<?php use DivingOS\Core\Http\CurrentRequest; $user = CurrentRequest::user(); ?>
<div class="stack">
  <div class="card">
    <h1 class="mt-0">Welcome back, <?= e($user['name']) ?></h1>
    <p class="muted">Account: <?= e($account['name'] ?? '—') ?> &middot; Role: <?= e($account['role_key'] ?? '—') ?></p>
  </div>

  <div class="card">
    <h2 class="mt-0">Platform modules</h2>
    <p class="muted">Stage 1 (Platform Core) is live. Domain modules ship one stage at a time.</p>
    <div class="grid-cards">
      <?php foreach ($modules as $module): ?>
        <div class="card">
          <div class="row" style="justify-content:space-between;align-items:center;">
            <strong><?= e($module['name']) ?></strong>
            <span class="badge badge-<?= e($module['status']) ?>"><?= e($module['status']) ?></span>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
