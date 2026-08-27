<div class="stack">
  <div class="row" style="justify-content:space-between;align-items:center;">
    <h1 class="mt-0">Dive Sites</h1>
    <div class="row">
      <a href="<?= e(app_url('maps')) ?>" class="btn btn-secondary">View map</a>
      <a href="<?= e(app_url('dive-sites/create')) ?>" class="btn btn-primary">Add a site</a>
    </div>
  </div>

  <div class="card">
    <?php if (empty($sites)): ?>
      <p class="muted">No dive sites yet. <a href="<?= e(app_url('dive-sites/create')) ?>">Add your first site</a> — or just log a dive and type a new site name there.</p>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead>
          <tr><th></th><th>Name</th><th>Type</th><th>Country</th><th>Typical depth</th><th>Dives</th><th></th></tr>
        </thead>
        <tbody>
          <?php foreach ($sites as $site): ?>
            <tr>
              <td>
                <form method="post" action="<?= e(app_url('dive-sites/' . $site['id'] . '/favourite')) ?>" style="margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-sm btn-secondary" title="Toggle favourite"><?= $site['is_favourite'] ? '★' : '☆' ?></button>
                </form>
              </td>
              <td><a href="<?= e(app_url('dive-sites/' . $site['id'])) ?>"><?= e($site['name']) ?></a></td>
              <td><?= e($site['site_type'] ?? '—') ?></td>
              <td><?= e($site['country'] ?? '—') ?></td>
              <td><span class="readout"><?= $site['typical_depth_display'] !== null ? e((string) $site['typical_depth_display']) . ' ' . e($site['depth_label']) : '—' ?></span></td>
              <td><?= (int) $site['dive_count'] ?></td>
              <td>
                <a href="<?= e(app_url('dive-sites/' . $site['id'] . '/edit')) ?>" class="btn btn-sm btn-secondary">Edit</a>
                <form method="post" action="<?= e(app_url('dive-sites/' . $site['id'] . '/delete')) ?>" onsubmit="return confirm('Delete this site? Dives logged here keep their record but lose the link.');" style="display:inline;margin:0;">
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
