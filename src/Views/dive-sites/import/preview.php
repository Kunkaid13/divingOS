<?php
use DivingOS\Core\Support\Units;

$rows = $preview['rows'];
$valid = array_filter($rows, static fn ($r) => $r['errors'] === []);
$new = array_filter($valid, static fn ($r) => $r['match'] === null);
$matches = array_filter($valid, static fn ($r) => $r['match'] !== null);
$problems = count($rows) - count($valid);
$depthLabel = Units::depthLabel($system);
?>
<div class="stack">
  <div class="page-head">
    <div>
      <h1><?= icon('upload') ?> Review dive sites</h1>
      <p class="page-sub"><?= e($preview['filename']) ?> &middot; nothing has been added yet</p>
    </div>
  </div>

  <div class="stat-row">
    <div class="stat-tile"><?= icon('pin') ?><div><div class="value"><?= count($rows) ?></div><div class="label">Found in file</div></div></div>
    <div class="stat-tile"><?= icon('plus') ?><div><div class="value"><?= count($new) ?></div><div class="label">New sites</div></div></div>
    <div class="stat-tile<?= $matches ? ' is-warn' : '' ?>"><?= icon('list') ?><div><div class="value"><?= count($matches) ?></div><div class="label">Already in your sites</div></div></div>
    <div class="stat-tile<?= $problems ? ' is-alert' : '' ?>"><?= icon('target') ?><div><div class="value"><?= $problems ?></div><div class="label">Can't import</div></div></div>
  </div>

  <form method="post" action="<?= e(app_url('dive-sites/import/' . $token . '/commit')) ?>" class="stack">
    <?= csrf_field() ?>

    <?php if ($matches): ?>
      <div class="card">
        <h2 class="section-label">Sites you already have</h2>
        <p class="muted" style="font-size:.9rem;">Matched by the same name, or a pin within 150 m of one of your sites.</p>
        <label style="display:flex;gap:8px;align-items:center;font-weight:400;"><input type="radio" name="duplicates" value="skip" checked style="width:auto;"> Skip them</label>
        <label style="display:flex;gap:8px;align-items:center;font-weight:400;"><input type="radio" name="duplicates" value="fill" style="width:auto;"> Fill in their empty fields from this file (nothing you've written is overwritten)</label>
      </div>
    <?php endif; ?>

    <div class="card">
      <div class="section-label">
        <span>Sites</span>
        <label style="display:flex;gap:6px;align-items:center;font-weight:400;letter-spacing:0;text-transform:none;margin:0;">
          <input type="checkbox" id="toggle-all" checked style="width:auto;"> Select all
        </label>
      </div>
      <div class="table-scroll">
        <table>
          <thead>
            <tr><th style="width:40px;"></th><th>Name</th><th>Location</th><th>Type</th><th>Depth</th><th>Coordinates</th><th>Species</th><th>Status</th></tr>
          </thead>
          <tbody>
          <?php foreach ($rows as $i => $row): ?>
            <?php $ok = $row['errors'] === []; ?>
            <tr<?= $ok ? '' : ' style="opacity:.6;"' ?>>
              <td><input type="checkbox" class="row-check" name="rows[]" value="<?= (int) $i ?>" <?= $ok ? 'checked' : 'disabled' ?> style="width:auto;" aria-label="Import <?= e($row['name'] ?: 'row ' . ($i + 1)) ?>"></td>
              <td>
                <strong><?= $row['name'] !== '' ? e($row['name']) : '<span class="muted">(no name)</span>' ?></strong>
                <?php if (!empty($row['description'])): ?><br><span class="muted" style="font-size:.8rem;"><?= e(mb_strimwidth((string) $row['description'], 0, 90, '…')) ?></span><?php endif; ?>
              </td>
              <td><?= e(implode(', ', array_filter([$row['region'], $row['country']]))) ?: '<span class="muted">—</span>' ?></td>
              <td><?= e(trim(($row['site_type'] ?? '') . ($row['water_body_type'] ? ' · ' . $row['water_body_type'] : ''), ' ·')) ?: '<span class="muted">—</span>' ?></td>
              <td class="readout"><?= $row['typical_depth_m'] !== null ? e((string) Units::depthToDisplay((float) $row['typical_depth_m'], $system)) . ' ' . e($depthLabel) : '<span class="muted">—</span>' ?></td>
              <td class="readout" style="font-size:.8rem;"><?= $row['latitude'] !== null ? e(number_format((float) $row['latitude'], 5) . ', ' . number_format((float) $row['longitude'], 5)) : '<span class="muted">—</span>' ?></td>
              <td><?php if (!empty($row['species'])): ?><span title="<?= e(implode(', ', array_column($row['species'], 'name'))) ?>"><?= count($row['species']) ?></span><?php else: ?><span class="muted">—</span><?php endif; ?></td>
              <td>
                <?php if (!$ok): ?>
                  <span class="badge badge-danger"><?= e(implode('; ', $row['errors'])) ?></span>
                <?php elseif ($row['match'] !== null): ?>
                  <span class="badge badge-warning">Exists</span>
                  <br><a href="<?= e(app_url('dive-sites/' . $row['match']['id'])) ?>" style="font-size:.8rem;" target="_blank" rel="noopener"><?= e($row['match']['name']) ?></a> <span class="muted" style="font-size:.8rem;">(<?= e($row['match']['reason']) ?>)</span>
                <?php else: ?>
                  <span class="badge badge-success">New</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="row" style="gap:var(--space-2);">
      <button type="submit" class="btn btn-primary"><?= icon('check') ?> Import selected sites</button>
      <button type="submit" class="btn btn-secondary" formaction="<?= e(app_url('dive-sites/import/' . $token . '/cancel')) ?>" formnovalidate>Cancel</button>
    </div>
  </form>
</div>

<script>
  (function () {
    var all = document.getElementById('toggle-all');
    if (!all) return;
    all.addEventListener('change', function () {
      document.querySelectorAll('.row-check:not(:disabled)').forEach(function (box) { box.checked = all.checked; });
    });
  })();
</script>
