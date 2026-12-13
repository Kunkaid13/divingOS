<?php use DivingOS\Core\Support\Money; ?>
<div class="stack">
  <div class="page-head">
    <div><h1><?= icon('tool') ?> Maintenance</h1><p class="page-sub">Service/repair/inspection history across all your equipment. Add a record from an item's own page.</p></div>
  </div>

  <div class="stat-row">
    <div class="stat-tile"><div class="value"><?= (int) $statusCounts['Overdue'] ?></div><div class="label">Overdue</div></div>
    <div class="stat-tile"><div class="value"><?= (int) $statusCounts['Due soon'] ?></div><div class="label">Due soon</div></div>
    <div class="stat-tile"><div class="value"><?= (int) $statusCounts['Up to date'] ?></div><div class="label">Up to date</div></div>
    <div class="stat-tile"><div class="value"><?= (int) $statusCounts['No service record'] ?></div><div class="label">No service record</div></div>
  </div>

  <div class="card">
    <h2 class="mt-0">Equipment status</h2>
    <?php if (empty($items)): ?>
      <p class="muted">No equipment yet. <a href="<?= e(app_url('equipment/create')) ?>">Add your first item</a>.</p>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Item</th><th>Status</th><th>Next due</th></tr></thead>
        <tbody>
          <?php foreach ($items as $item): ?>
            <tr>
              <td><a href="<?= e(app_url('equipment/' . $item['id'])) ?>"><?= e(trim(($item['manufacturer'] ?? '') . ' ' . ($item['model'] ?? '') . ' — ' . $item['equipment_type'])) ?></a></td>
              <td><span class="badge badge-<?= e($item['due_status']['badge']) ?>"><?= e($item['due_status']['label']) ?></span></td>
              <td><?= e($item['latest_next_due_date'] ?? '—') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2 class="mt-0">Recent records</h2>
    <?php if (empty($records)): ?>
      <p class="muted">No maintenance recorded yet.</p>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Date</th><th>Item</th><th>Type</th><th>Provider</th><th>Cost</th><th>Next due</th></tr></thead>
        <tbody>
          <?php foreach ($records as $record): ?>
            <tr>
              <td><?= e($record['service_date']) ?></td>
              <td><a href="<?= e(app_url('equipment/' . $record['equipment_id'])) ?>"><?= e(trim(($record['manufacturer'] ?? '') . ' ' . ($record['model'] ?? '') . ' — ' . $record['equipment_type'])) ?></a></td>
              <td><?= e($record['maintenance_type']) ?></td>
              <td><?= e($record['provider'] ?? '—') ?></td>
              <td><?= $record['cost'] !== null ? e(Money::format($record['cost'], $currency)) : '—' ?></td>
              <td><?= e($record['next_due_date'] ?? '—') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>
  </div>

  <a href="<?= e(app_url('equipment')) ?>" class="btn btn-secondary">&larr; Back to Equipment</a>
</div>
