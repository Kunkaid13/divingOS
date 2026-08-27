<div class="stack">
  <div class="row" style="justify-content:space-between;align-items:center;">
    <h1 class="mt-0">Equipment</h1>
    <a href="<?= e(app_url('equipment/create')) ?>" class="btn btn-primary">Add equipment</a>
  </div>

  <div class="row">
    <div class="stat-tile"><div class="value"><?= (int) $statusCounts['Overdue'] ?></div><div class="label">Overdue</div></div>
    <div class="stat-tile"><div class="value"><?= (int) $statusCounts['Due soon'] ?></div><div class="label">Due soon</div></div>
    <div class="stat-tile"><div class="value"><?= (int) $statusCounts['Up to date'] ?></div><div class="label">Up to date</div></div>
    <div class="stat-tile"><div class="value"><?= (int) $statusCounts['No service record'] ?></div><div class="label">No service record</div></div>
  </div>

  <div class="card">
    <?php if (empty($items)): ?>
      <p class="muted">No equipment yet. <a href="<?= e(app_url('equipment/create')) ?>">Add your first item</a>.</p>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Type</th><th>Manufacturer / Model</th><th>Status</th><th>Dives used on</th><th>Maintenance</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($items as $item): ?>
            <tr>
              <td><a href="<?= e(app_url('equipment/' . $item['id'])) ?>"><?= e($item['equipment_type']) ?></a></td>
              <td><?= e(trim(($item['manufacturer'] ?? '') . ' ' . ($item['model'] ?? ''))) ?: '—' ?></td>
              <td><span class="badge badge-<?= $item['status'] === 'Active' ? 'active' : 'planned' ?>"><?= e($item['status']) ?></span></td>
              <td><?= (int) $item['dive_count'] ?></td>
              <td><span class="badge badge-<?= e($item['due_status']['badge']) ?>"><?= e($item['due_status']['label']) ?></span></td>
              <td>
                <a href="<?= e(app_url('equipment/' . $item['id'] . '/edit')) ?>" class="btn btn-sm btn-secondary">Edit</a>
                <form method="post" action="<?= e(app_url('equipment/' . $item['id'] . '/delete')) ?>" onsubmit="return confirm('Delete this equipment item? Maintenance history goes with it.');" style="display:inline;margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-sm btn-secondary" style="color:var(--color-danger);">Delete</button>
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
