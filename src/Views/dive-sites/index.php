<div class="stack">
  <div class="page-head">
    <div><h1><?= icon('pin') ?> Dive Sites</h1><p class="page-sub">Explore dive locations</p></div>
    <div class="page-actions">
      <?php if (module_on('maps')): ?><a href="<?= e(app_url('maps')) ?>" class="btn btn-secondary">View map</a><?php endif; ?>
      <a href="<?= e(app_url('dive-sites/import')) ?>" class="btn btn-secondary"><?= icon('upload') ?> Import</a>
      <a href="<?= e(app_url('dive-sites/create')) ?>" class="btn btn-primary"><?= icon('plus') ?> Add a site</a>
    </div>
  </div>

  <?php if (!empty($_GET['imported'])): ?>
    <div class="alert alert-success">
      Import complete: <?= (int) ($_GET['created'] ?? 0) ?> site<?= (int) ($_GET['created'] ?? 0) === 1 ? '' : 's' ?> added<?php if ((int) ($_GET['updated'] ?? 0) > 0): ?>, <?= (int) $_GET['updated'] ?> existing site<?= (int) $_GET['updated'] === 1 ? '' : 's' ?> filled in<?php endif; ?><?php if ((int) ($_GET['skipped'] ?? 0) > 0): ?>, <?= (int) $_GET['skipped'] ?> skipped<?php endif; ?>.
    </div>
  <?php endif; ?>

  <?php $mapped = array_values(array_filter($sites, static fn ($s) => $s['latitude'] !== null && $s['longitude'] !== null)); ?>
  <div class="layout-sidebar">
    <form class="card stack-sm" method="get" action="<?= e(app_url('dive-sites')) ?>">
      <h2 class="section-label"><?= icon('filter') ?> Filter sites</h2>
      <label for="f-country" class="mb-0">Country</label>
      <select id="f-country" name="country">
        <option value="">All countries</option>
        <?php foreach ($countries as $c): ?><option value="<?= e($c) ?>" <?= $filters['country'] === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
      </select>
      <label for="f-depth" class="mb-0">Depth</label>
      <select id="f-depth" name="depth">
        <option value="">All depths</option>
        <option value="shallow" <?= $filters['depth'] === 'shallow' ? 'selected' : '' ?>>Shallow (under 12 m)</option>
        <option value="mid" <?= $filters['depth'] === 'mid' ? 'selected' : '' ?>>12 – 30 m</option>
        <option value="deep" <?= $filters['depth'] === 'deep' ? 'selected' : '' ?>>Deep (30 m +)</option>
      </select>
      <label for="f-type" class="mb-0">Type</label>
      <select id="f-type" name="type">
        <option value="">All types</option>
        <?php foreach ($types as $t): ?><option value="<?= e($t) ?>" <?= $filters['type'] === $t ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
      </select>
      <button type="submit" class="btn btn-primary btn-block" style="margin-top:var(--space-2);">Apply filters</button>
      <?php if (array_filter($filters)): ?><a class="btn btn-secondary btn-block" href="<?= e(app_url('dive-sites')) ?>">Clear</a><?php endif; ?>
      <div class="stat-tile" style="margin-top:var(--space-2);box-shadow:none;"><?= icon('pin') ?><div><div class="value"><?= count($sites) ?></div><div class="label"><?= count($sites) === $totalSites ? 'Dive sites' : 'of ' . (int) $totalSites . ' sites' ?></div></div></div>
    </form>

    <div class="card" style="padding:var(--space-2);">
      <link rel="stylesheet" href="<?= e(asset('vendor/leaflet/leaflet.css')) ?>">
      <div id="sites-map" style="height:420px;"></div>
      <?php if (empty($mapped)): ?>
        <p class="muted" style="margin:var(--space-2);">None of these sites have GPS coordinates yet — edit a site and add its latitude and longitude to pin it here.</p>
      <?php endif; ?>
      <script src="<?= e(asset('vendor/leaflet/leaflet.js')) ?>"></script>
      <script src="<?= e(asset('js/map.js')) ?>"></script>
      <script>
        DivingOS.initMap('sites-map', {
          tileUrlTemplate: <?= json_encode($tileUrlTemplate) ?>,
          attribution: <?= json_encode($attribution) ?>,
          maxZoom: <?= (int) $maxZoom ?>
        }, <?= json_encode(array_map(static fn (array $s) => [
            'lat' => (float) $s['latitude'],
            'lng' => (float) $s['longitude'],
            'popupHtml' => '<strong>' . e($s['name']) . '</strong>'
                . ($s['typical_depth_display'] !== null ? '<br>' . e((string) $s['typical_depth_display']) . ' ' . e($s['depth_label']) : '')
                . '<br><a href="' . e(app_url('dive-sites/' . $s['id'])) . '">View site &rarr;</a>',
        ], $mapped)) ?>, { defaultCenter: [-20, 30], defaultZoom: 3 });
      </script>
    </div>
  </div>

  <div class="card">
    <?php if (empty($sites)): ?>
      <?php if ($totalSites > 0): ?>
        <p class="muted">No sites match these filters. <a href="<?= e(app_url('dive-sites')) ?>">Clear filters</a>.</p>
      <?php else: ?>
        <p class="muted">No dive sites yet. <a href="<?= e(app_url('dive-sites/create')) ?>">Add your first site</a> — or just log a dive and type a new site name there.</p>
      <?php endif; ?>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead>
          <tr><th></th><th>Name</th><th>Type</th><th>Country</th><th>Typical depth</th><th>Dives</th><th class="actions">Actions</th></tr>
        </thead>
        <tbody>
          <?php foreach ($sites as $site): ?>
            <tr>
              <td>
                <form method="post" action="<?= e(app_url('dive-sites/' . $site['id'] . '/favourite')) ?>" style="margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="icon-btn" title="Toggle favourite" aria-label="Toggle favourite" style="<?= $site['is_favourite'] ? 'color:var(--color-warning);' : '' ?>"><?= $site['is_favourite'] ? '★' : '☆' ?></button>
                </form>
              </td>
              <td><a href="<?= e(app_url('dive-sites/' . $site['id'])) ?>"><?= e($site['name']) ?></a></td>
              <td><?= e($site['site_type'] ?? '—') ?></td>
              <td><?= e($site['country'] ?? '—') ?></td>
              <td><span class="readout"><?= $site['typical_depth_display'] !== null ? e((string) $site['typical_depth_display']) . ' ' . e($site['depth_label']) : '—' ?></span></td>
              <td><?= (int) $site['dive_count'] ?></td>
              <td>
                <a href="<?= e(app_url('dive-sites/' . $site['id'] . '/edit')) ?>" class="icon-btn" title="Edit" aria-label="Edit"><?= icon('edit') ?></a>
                <form method="post" action="<?= e(app_url('dive-sites/' . $site['id'] . '/delete')) ?>" onsubmit="return confirm('Delete this site? Dives logged here keep their record but lose the link.');" style="display:inline;margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="icon-btn danger" title="Delete" aria-label="Delete"><?= icon('trash') ?></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>
  </div>
</div>
