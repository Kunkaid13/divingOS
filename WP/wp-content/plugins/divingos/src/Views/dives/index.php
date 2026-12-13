<div class="stack">
  <div class="page-head">
    <div><h1><?= icon('wave') ?> Dive Log</h1><p class="page-sub">Your recorded dives</p></div>
    <a href="<?= e(app_url('dives/create')) ?>" class="btn btn-primary"><?= icon('plus') ?> Log a dive</a>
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
            <th class="actions">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($dives as $dive): ?>
            <tr>
              <td class="readout muted"><?= $dive['dive_number'] !== null ? str_pad((string) $dive['dive_number'], 3, '0', STR_PAD_LEFT) : '—' ?></td>
              <td><?= e(date('d M Y', strtotime($dive['dive_date']))) ?></td>
              <td><a href="<?= e(app_url('dives/' . $dive['id'])) ?>"><?= e($dive['dive_site_name']) ?></a></td>
              <td><?= e($dive['dive_type'] ?? '—') ?></td>
              <td><span class="readout"><?= $dive['max_depth_display'] !== null ? e((string) $dive['max_depth_display']) . ' ' . e($depthLabel) : '—' ?></span></td>
              <td><span class="readout"><?= $dive['duration_minutes'] !== null ? e((string) $dive['duration_minutes']) . ' min' : '—' ?></span></td>
              <td class="actions">
                <a href="<?= e(app_url('dives/' . $dive['id'] . '/edit')) ?>" class="icon-btn" title="Edit" aria-label="Edit"><?= icon('edit') ?></a>
                <form method="post" action="<?= e(app_url('dives/' . $dive['id'] . '/delete')) ?>" onsubmit="return confirm('Delete this dive? This cannot be undone.');" style="display:inline;margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="icon-btn danger" title="Delete" aria-label="Delete"><?= icon('trash') ?></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>

      <?php if ($totalPages > 1): ?>
        <?php
        $pageUrl = static fn (int $p): string => app_url('dives') . '?page=' . $p;
        $window = array_unique(array_filter([1, $page - 1, $page, $page + 1, $totalPages], static fn ($p) => $p >= 1 && $p <= $totalPages));
        sort($window);
        ?>
        <nav class="pager" aria-label="Dive log pages">
          <?php if ($page > 1): ?><a href="<?= e($pageUrl($page - 1)) ?>" aria-label="Previous page">&lsaquo;</a><?php endif; ?>
          <?php $prev = 0; foreach ($window as $p): ?>
            <?php if ($p - $prev > 1): ?><span>&hellip;</span><?php endif; ?>
            <?php if ($p === $page): ?><span class="current" aria-current="page"><?= $p ?></span><?php else: ?><a href="<?= e($pageUrl($p)) ?>"><?= $p ?></a><?php endif; ?>
          <?php $prev = $p; endforeach; ?>
          <?php if ($page < $totalPages): ?><a href="<?= e($pageUrl($page + 1)) ?>" aria-label="Next page">&rsaquo;</a><?php endif; ?>
        </nav>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
