<div class="stack">
  <div class="row" style="justify-content:space-between;align-items:center;">
    <h1 class="mt-0">Dive Log</h1>
    <a href="<?= e(app_url('dives/create')) ?>" class="btn btn-primary">Log a dive</a>
  </div>

  <div class="card">
    <?php if (empty($dives)): ?>
      <p class="muted">No dives logged yet. <a href="<?= e(app_url('dives/create')) ?>">Log your first dive</a>.</p>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Date</th>
            <th>Site</th>
            <th>Type</th>
            <th>Max depth</th>
            <th>Duration</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($dives as $dive): ?>
            <tr>
              <td><?= e((string) ($dive['dive_number'] ?? '—')) ?></td>
              <td><?= e($dive['dive_date']) ?></td>
              <td><a href="<?= e(app_url('dives/' . $dive['id'])) ?>"><?= e($dive['dive_site_name']) ?></a></td>
              <td><?= e($dive['dive_type'] ?? '—') ?></td>
              <td><span class="readout"><?= $dive['max_depth_display'] !== null ? e((string) $dive['max_depth_display']) . ' ' . e($depthLabel) : '—' ?></span></td>
              <td><span class="readout"><?= $dive['duration_minutes'] !== null ? e((string) $dive['duration_minutes']) . ' min' : '—' ?></span></td>
              <td>
                <a href="<?= e(app_url('dives/' . $dive['id'] . '/edit')) ?>" class="btn btn-sm btn-secondary">Edit</a>
                <form method="post" action="<?= e(app_url('dives/' . $dive['id'] . '/delete')) ?>" onsubmit="return confirm('Delete this dive? This cannot be undone.');" style="display:inline;margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-sm btn-secondary" style="color:var(--color-danger);">Delete</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>

      <?php if ($totalPages > 1): ?>
        <div class="row" style="justify-content:center;margin-top:var(--space-3);">
          <?php if ($page > 1): ?>
            <a class="btn btn-sm btn-secondary" href="<?= e(app_url('dives')) ?>?page=<?= $page - 1 ?>">&larr; Prev</a>
          <?php endif; ?>
          <span class="muted">Page <?= (int) $page ?> of <?= (int) $totalPages ?></span>
          <?php if ($page < $totalPages): ?>
            <a class="btn btn-sm btn-secondary" href="<?= e(app_url('dives')) ?>?page=<?= $page + 1 ?>">Next &rarr;</a>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
