<?php
$statusBadge = static fn (string $status): string => match ($status) {
    'Completed' => 'active',
    'Cancelled' => 'disabled',
    'Booked', 'Confirmed' => 'success',
    default => 'planned',
};
$dates = static function (array $t): string {
    if (!$t['start_date']) {
        return 'Dates not set';
    }
    $start = strtotime($t['start_date']);
    if (!$t['end_date']) {
        return date('j M Y', $start);
    }
    $end = strtotime($t['end_date']);

    return date('Y-m', $start) === date('Y-m', $end)
        ? date('j', $start) . ' – ' . date('j M Y', $end)
        : date('j M', $start) . ' – ' . date('j M Y', $end);
};
?>
<div class="stack">
  <div class="page-head">
    <div><h1><?= icon('plane') ?> Trips</h1><p class="page-sub">Plan and manage your diving trips</p></div>
    <div class="page-actions">
      <a href="<?= e(app_url('trips/import')) ?>" class="btn btn-secondary"><?= icon('upload') ?> Import plan</a>
      <a href="<?= e(app_url('trips/create')) ?>" class="btn btn-primary"><?= icon('plus') ?> New trip</a>
    </div>
  </div>

  <?php if (empty($trips)): ?>
    <div class="card"><p class="muted mb-0">No trips planned yet. <a href="<?= e(app_url('trips/create')) ?>">Plan your first trip</a>.</p></div>
  <?php else: ?>
    <div class="layout-split">
      <div class="card stack-sm" style="padding:var(--space-2);">
        <?php foreach ($trips as $trip): ?>
          <?php $cover = $covers[(int) $trip['id']] ?? null; ?>
          <a class="trip-row<?= $selected && (int) $selected['id'] === (int) $trip['id'] ? ' active' : '' ?>" href="<?= e(app_url('trips')) ?>?trip=<?= (int) $trip['id'] ?>">
            <span class="trip-thumb scene <?= e(scene_class('trip' . $trip['id'])) ?>"><?php if ($cover): ?><img src="<?= e(app_url('media/' . $cover . '/thumb')) ?>" alt="" loading="lazy"><?php endif; ?></span>
            <span class="who"><strong><?= e($trip['name']) ?></strong><span><?= e($dates($trip)) ?></span></span>
            <span class="badge badge-<?= e($statusBadge((string) $trip['status'])) ?>"><?= e($trip['status']) ?></span>
          </a>
        <?php endforeach; ?>
      </div>

      <?php if ($selected): ?>
        <?php $cover = $covers[(int) $selected['id']] ?? null; ?>
        <div class="card card-flush">
          <div class="tile tile-wide scene <?= e(scene_class('trip' . $selected['id'])) ?>" style="border:none;border-radius:0;aspect-ratio:auto;height:220px;">
            <?php if ($cover): ?><img src="<?= e(app_url('media/' . $cover . '/thumb')) ?>" alt=""><?php endif; ?>
          </div>
          <div class="stack-sm" style="padding:var(--space-4);">
            <div class="row" style="justify-content:space-between;align-items:center;">
              <h2 class="mb-0"><?= e($selected['name']) ?></h2>
              <span class="badge badge-<?= e($statusBadge((string) $selected['status'])) ?>"><?= e($selected['status']) ?></span>
            </div>
            <span class="muted"><?= icon('pin') ?> <?= e($selected['destination'] ?: 'Destination not set') ?> &middot; <?= icon('calendar') ?> <?= e($dates($selected)) ?></span>
            <?php if (!empty($selected['notes'])): ?>
              <p class="mb-0" style="color:#d3d8ff;"><?= e(mb_strimwidth(trim(preg_replace('/\s+/', ' ', (string) $selected['notes'])), 0, 220, '…')) ?></p>
            <?php endif; ?>
            <?php if ($selectedProgress && $selectedProgress['total'] > 0): ?>
              <div style="margin-top:var(--space-2);">
                <div class="row" style="justify-content:space-between;font-size:.82rem;" ><span class="muted">Planning checklist</span><span><?= (int) $selectedProgress['done'] ?> of <?= (int) $selectedProgress['total'] ?> done</span></div>
                <div class="progress" style="margin-top:6px;"><span style="width:<?= (float) $selectedProgress['percent'] ?>%;"></span></div>
              </div>
            <?php endif; ?>
            <div class="row" style="margin-top:var(--space-2);align-items:center;">
              <a href="<?= e(app_url('trips/' . $selected['id'])) ?>" class="btn btn-primary">View details</a>
              <a href="<?= e(app_url('trips/' . $selected['id'] . '/edit')) ?>" class="btn btn-secondary"><?= icon('edit') ?> Edit</a>
              <?php if ($selected['status'] === 'Completed'): ?>
                <a href="<?= e(app_url('trips/' . $selected['id'] . '/album')) ?>" class="btn btn-secondary"><?= icon('book') ?> Trip album</a>
              <?php endif; ?>
              <form method="post" action="<?= e(app_url('trips/' . $selected['id'] . '/delete')) ?>" onsubmit="return confirm('Delete this trip? Dives linked to it will keep their own records but lose the trip link.');" style="margin:0 0 0 auto;">
                <?= csrf_field() ?>
                <button type="submit" class="icon-btn danger" title="Delete trip" aria-label="Delete trip"><?= icon('trash') ?></button>
              </form>
            </div>
          </div>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>
