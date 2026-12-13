<div class="stack">

  <section id="overview">
    <h1 class="mt-0">Overview</h1>
    <div class="stat-row">
      <div class="stat-tile"><div class="value"><?= (int) $userCount ?></div><div class="label">Users</div></div>
      <div class="stat-tile"><div class="value"><?= (int) $accountCount ?></div><div class="label">Accounts</div></div>
      <div class="stat-tile">
        <div class="value"><?= $health['db_connected'] ? 'OK' : 'DOWN' ?></div>
        <div class="label">Database</div>
      </div>
      <div class="stat-tile">
        <div class="value">PHP <?= e($health['php_version']) ?></div>
        <div class="label">Runtime</div>
      </div>
      <div class="stat-tile">
        <div class="value"><?= ($health['media_writable'] && $health['logs_writable']) ? 'OK' : 'CHECK' ?></div>
        <div class="label">Storage writable</div>
      </div>
    </div>
  </section>

  <section id="modules" class="card">
    <h2 class="mt-0">Modules</h2>
    <div class="table-scroll">
      <table>
      <thead><tr><th>Module</th><th>Key</th><th>Version</th><th>Status</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($modules as $module): ?>
          <tr>
            <td><?= e($module['name']) ?></td>
            <td class="muted"><?= e($module['key']) ?></td>
            <td><?= e($module['version']) ?></td>
            <td><span class="badge badge-<?= e($module['status']) ?>"><?= e($module['status']) ?></span></td>
            <td>
              <?php if ($module['status'] !== 'planned'): ?>
                <form method="post" action="<?= e(app_url('admin/modules/' . $module['key'] . '/toggle')) ?>" style="margin:0">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-sm btn-secondary">
                    <?= $module['status'] === 'active' ? 'Disable' : 'Enable' ?>
                  </button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
      </div>
  </section>

  <section id="flags" class="card">
    <h2 class="mt-0">Feature flags</h2>
    <div class="table-scroll">
      <table>
      <thead><tr><th>Key</th><th>Description</th><th>Global</th><th>Rollout %</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($flags as $flag): ?>
          <tr>
            <td><code><?= e($flag['key']) ?></code></td>
            <td class="muted"><?= e($flag['description'] ?? '') ?></td>
            <td><span class="badge <?= $flag['enabled_global'] ? 'badge-active' : 'badge-planned' ?>"><?= $flag['enabled_global'] ? 'on' : 'off' ?></span></td>
            <td><?= (int) $flag['rollout_percentage'] ?>%</td>
            <td>
              <form method="post" action="<?= e(app_url('admin/flags/' . $flag['key'] . '/toggle')) ?>" style="margin:0">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-sm btn-secondary"><?= $flag['enabled_global'] ? 'Turn off' : 'Turn on' ?></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
      </div>
  </section>

  <section id="audit" class="card">
    <h2 class="mt-0">Recent audit log</h2>
    <div class="table-scroll">
      <table>
      <thead><tr><th>When</th><th>Action</th><th>User</th><th>Details</th></tr></thead>
      <tbody>
        <?php foreach ($auditLog as $entry): ?>
          <tr>
            <td class="muted"><?= e($entry['created_at']) ?></td>
            <td><?= e($entry['action']) ?></td>
            <td><?= e($entry['user_name'] ?? '—') ?></td>
            <td class="muted"><?= e($entry['meta'] ?? '') ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($auditLog)): ?>
          <tr><td colspan="4" class="muted">No audit events yet.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
      </div>
  </section>

</div>
