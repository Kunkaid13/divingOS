<?php
use DivingOS\Core\Http\View;
use DivingOS\Core\Support\Money;

$fmt = static fn ($value, string $suffix = '') => $value === null || $value === '' ? '—' : e((string) $value) . $suffix;
?>
<div class="stack">
  <div class="row" style="justify-content:space-between;align-items:center;">
    <h1 class="mt-0"><?= e(trim(($item['manufacturer'] ?? '') . ' ' . ($item['model'] ?? '') . ' — ' . $item['equipment_type'])) ?></h1>
    <div class="row">
      <span class="badge badge-<?= e($dueStatus['badge']) ?>"><?= e($dueStatus['label']) ?></span>
      <a href="<?= e(app_url('equipment/' . $item['id'] . '/edit')) ?>" class="btn btn-secondary">Edit</a>
      <form method="post" action="<?= e(app_url('equipment/' . $item['id'] . '/delete')) ?>" onsubmit="return confirm('Delete this equipment item? Maintenance history goes with it.');" style="margin:0;">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-secondary" style="color:var(--color-danger);">Delete</button>
      </form>
    </div>
  </div>

  <?php if (!empty($_GET['maintenance_error'])): ?>
    <div class="alert alert-error"><?= e($_GET['maintenance_error']) ?></div>
  <?php endif; ?>

  <div class="card">
    <h2 class="mt-0">Details</h2>
    <div class="table-scroll">
      <table>
      <tr><th>Type</th><td><?= $fmt($item['equipment_type']) ?></td><th>Status</th><td><?= $fmt($item['status']) ?></td></tr>
      <tr><th>Serial number</th><td><?= $fmt($item['serial_number']) ?></td><th>Dives used on</th><td><?= (int) $item['dive_count'] ?></td></tr>
      <tr><th>Purchase date</th><td><?= $fmt($item['purchase_date']) ?></td><th>Purchase price</th><td><?= $fmt(Money::format($item['purchase_price'], $currency)) ?></td></tr>
      <tr><th>Warranty expires</th><td><?= $fmt($item['warranty_expires']) ?></td><th>Supplier</th><td><?= $fmt($item['supplier']) ?></td></tr>
    </table>
      </div>
    <?php if (!empty($item['notes'])): ?>
      <p style="white-space:pre-wrap;margin-top:var(--space-3);"><?= e($item['notes']) ?></p>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2 class="mt-0">Photos &amp; documents</h2>
    <?php $redirectTo = 'equipment/' . $item['id']; ?>
    <?= View::render('media/_upload_form', ['redirectTo' => $redirectTo, 'entityType' => 'equipment', 'entityId' => $item['id']], null) ?>
    <?= View::render('media/_grid', ['items' => $media, 'redirectTo' => $redirectTo], null) ?>
  </div>

  <div class="card">
    <h2 class="mt-0">Maintenance history</h2>
    <?php if (empty($maintenance)): ?>
      <p class="muted">No maintenance recorded yet.</p>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Date</th><th>Type</th><th>Provider</th><th>Cost</th><th>Next due</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($maintenance as $record): ?>
            <tr>
              <td><?= e($record['service_date']) ?></td>
              <td><?= e($record['maintenance_type']) ?></td>
              <td><?= $fmt($record['provider']) ?></td>
              <td><?= $fmt(Money::format($record['cost'], $currency)) ?></td>
              <td><?= $fmt($record['next_due_date']) ?></td>
              <td>
                <form method="post" action="<?= e(app_url('equipment/' . $item['id'] . '/maintenance/' . $record['id'] . '/delete')) ?>" onsubmit="return confirm('Delete this record?');" style="margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-sm btn-secondary">Delete</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>

    <h3>Add a record</h3>
    <form method="post" action="<?= e(app_url('equipment/' . $item['id'] . '/maintenance')) ?>">
      <?= csrf_field() ?>
      <div class="row">
        <div class="form-group">
          <label for="maintenance_type">Type *</label>
          <select id="maintenance_type" name="maintenance_type">
            <?php foreach ($maintenanceTypes as $opt): ?><option value="<?= e($opt) ?>"><?= e($opt) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="provider">Provider</label>
          <input type="text" id="provider" name="provider">
        </div>
        <div class="form-group">
          <label for="service_date">Service date *</label>
          <input type="date" id="service_date" name="service_date" value="<?= e(date('Y-m-d')) ?>" required>
        </div>
        <div class="form-group">
          <label for="cost">Cost</label>
          <input type="text" id="cost" name="cost">
        </div>
        <div class="form-group">
          <label for="next_due_date">Next due date</label>
          <input type="date" id="next_due_date" name="next_due_date">
        </div>
        <div class="form-group">
          <label for="service_interval_days">Or interval (days)</label>
          <input type="text" id="service_interval_days" name="service_interval_days" placeholder="e.g. 365">
        </div>
      </div>
      <div class="form-group">
        <label for="maintenance_notes">Notes</label>
        <textarea id="maintenance_notes" name="notes" rows="2"></textarea>
      </div>
      <button type="submit" class="btn btn-primary btn-sm">Add record</button>
    </form>
  </div>

  <div class="card">
    <h2 class="mt-0">Dives used on (<?= count($dives) ?>)</h2>
    <?php if (empty($dives)): ?>
      <p class="muted">Not linked to any dives yet — link it from a dive's edit form.</p>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>#</th><th>Date</th><th>Site</th></tr></thead>
        <tbody>
          <?php foreach ($dives as $d): ?>
            <tr>
              <td><a href="<?= e(app_url('dives/' . $d['id'])) ?>"><?= e((string) ($d['dive_number'] ?? $d['id'])) ?></a></td>
              <td><?= e($d['dive_date']) ?></td>
              <td><?= e($d['dive_site_name']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>
  </div>

  <a href="<?= e(app_url('equipment')) ?>" class="btn btn-secondary">&larr; Back to Equipment</a>
</div>
