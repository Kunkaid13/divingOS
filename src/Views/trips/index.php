<div class="stack">
  <div class="row" style="justify-content:space-between;align-items:center;">
    <h1 class="mt-0">Trips</h1>
    <a href="<?= e(app_url('trips/create')) ?>" class="btn btn-primary">Plan a trip</a>
  </div>

  <div class="card">
    <?php if (empty($trips)): ?>
      <p class="muted">No trips planned yet. <a href="<?= e(app_url('trips/create')) ?>">Plan your first trip</a>.</p>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Name</th><th>Destination</th><th>Dates</th><th>Status</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($trips as $trip): ?>
            <tr>
              <td><a href="<?= e(app_url('trips/' . $trip['id'])) ?>"><?= e($trip['name']) ?></a></td>
              <td><?= e($trip['destination'] ?? '—') ?></td>
              <td><?= e($trip['start_date'] ?? '—') ?><?= $trip['end_date'] ? ' – ' . e($trip['end_date']) : '' ?></td>
              <td><span class="badge badge-<?= $trip['status'] === 'Completed' ? 'active' : ($trip['status'] === 'Cancelled' ? 'disabled' : 'planned') ?>"><?= e($trip['status']) ?></span></td>
              <td>
                <a href="<?= e(app_url('trips/' . $trip['id'] . '/edit')) ?>" class="btn btn-sm btn-secondary">Edit</a>
                <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/delete')) ?>" onsubmit="return confirm('Delete this trip? Dives linked to it will keep their own records but lose the trip link.');" style="display:inline;margin:0;">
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
