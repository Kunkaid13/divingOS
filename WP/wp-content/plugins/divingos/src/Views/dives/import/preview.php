<?php
$import = $preview['import'];
$fmt = static fn ($value, string $suffix = '') => $value === null || $value === '' ? '—' : e((string) $value) . $suffix;
?>
<div class="stack">
  <h1 class="mt-0">Review import</h1>
  <p class="muted">From <?= e($import['device_manufacturer'] ?? 'unknown source') ?>. Nothing has been added to your logbook yet — confirm below to actually create these dives, or cancel to discard.</p>

  <?php if (!empty($_GET['import_error'])): ?>
    <div class="alert alert-error"><?= e($_GET['import_error']) ?></div>
  <?php endif; ?>

  <div class="card">
    <div class="stat-row">
      <div class="stat-tile"><div class="value"><?= (int) $preview['dive_count'] ?></div><div class="label">Dives found</div></div>
      <div class="stat-tile"><div class="value"><?= (int) $preview['site_count'] ?></div><div class="label">Dive sites</div></div>
      <div class="stat-tile"><div class="value"><?= (int) $preview['signature_count'] ?></div><div class="label">Signatures found</div></div>
      <?php if ($preview['date_range']): ?>
        <div class="stat-tile"><div class="value" style="font-size:1.1rem;"><?= e($preview['date_range'][0]) ?> &ndash; <?= e($preview['date_range'][1]) ?></div><div class="label">Date range</div></div>
      <?php endif; ?>
    </div>
    <p class="muted" style="margin-top:var(--space-3);">Dives already in your logbook from a previous import of this same file are skipped automatically, not duplicated. A signature only attaches to a specific Buddy/Dive Master role when that dive names one — otherwise it's kept as a regular dive photo instead of guessing who signed.</p>
  </div>

  <div class="card">
    <h2 class="mt-0">Most recent dives in this file</h2>
    <div class="table-scroll">
      <table>
      <thead><tr><th>Date</th><th>Site</th><th>Depth</th><th>Duration</th><th>Buddy</th><th>Dive master</th><th>Signature</th></tr></thead>
      <tbody>
        <?php foreach (array_reverse($preview['sample_dives']) as $d): ?>
          <tr>
            <td><?= e($d['dive_date']) ?></td>
            <td><?= $fmt($d['site_name']) ?></td>
            <td><span class="readout"><?= $d['max_depth_m'] !== null ? e((string) $d['max_depth_m']) . ' m' : '—' ?></span></td>
            <td><span class="readout"><?= $d['duration_minutes'] !== null ? e((string) $d['duration_minutes']) . ' min' : '—' ?></span></td>
            <td><?= $fmt($d['buddy']) ?></td>
            <td><?= $fmt($d['dive_master']) ?></td>
            <td><?= $d['signature_file'] !== null ? '✓' : '—' ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
      </div>
  </div>

  <div class="row">
    <form method="post" action="<?= e(app_url('dives/import/' . $import['id'] . '/commit')) ?>">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-primary">Import <?= (int) $preview['dive_count'] ?> dives</button>
    </form>
    <form method="post" action="<?= e(app_url('dives/import/' . $import['id'] . '/cancel')) ?>">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-secondary">Cancel &amp; discard</button>
    </form>
  </div>
</div>
