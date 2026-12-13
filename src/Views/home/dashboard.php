<?php
use DivingOS\Core\Http\CurrentRequest;

$user = CurrentRequest::user();
$firstName = explode(' ', trim((string) ($user['name'] ?? '')))[0] ?: 'diver';
$hours = intdiv($totals['minutes'], 60);
$mins = $totals['minutes'] % 60;
$maxMonth = max(1, max($perMonth));
$monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
$divesOn = module_on('dive.logging');
$fmtDate = static fn (?string $d): string => $d ? date('j F Y', strtotime($d)) : '';
?>
<div class="stack">
  <div class="page-head">
    <div>
      <h1>Expedition overview</h1>
      <p class="page-sub">Welcome back, <?= e($firstName) ?> &middot; Ready for your next dive?</p>
    </div>
    <?php if ($divesOn): ?>
    <div class="page-actions">
      <a href="<?= e(app_url('dives/import')) ?>" class="btn btn-secondary"><?= icon('upload') ?> Import</a>
      <a href="<?= e(app_url('dives/create')) ?>" class="btn btn-primary"><?= icon('plus') ?> Log a dive</a>
    </div>
    <?php endif; ?>
  </div>

  <?php if ($divesOn): ?>

  <div class="stat-row">
    <div class="stat-tile"><?= icon('mask') ?><div><div class="value"><?= number_format($totals['dives']) ?></div><div class="label">Total dives</div></div></div>
    <div class="stat-tile"><?= icon('gauge') ?><div><div class="value"><?= $totals['max_depth'] !== null ? e((string) $totals['max_depth']) . '<small>' . e($depthLabel) . '</small>' : '—' ?></div><div class="label">Max depth</div></div></div>
    <div class="stat-tile"><?= icon('clock') ?><div><div class="value"><?= $hours ?><small>h</small> <?= $mins ?><small>m</small></div><div class="label">Bottom time</div></div></div>
    <div class="stat-tile"><?= icon('pin') ?><div><div class="value"><?= number_format($totals['sites']) ?></div><div class="label">Dive sites</div></div></div>
  </div>

  <div class="layout-split">
    <div class="card">
      <h2 class="section-label">Latest dive <?php if ($latestDive): ?><a href="<?= e(app_url('dives')) ?>">All dives &rarr;</a><?php endif; ?></h2>
      <?php if (!$latestDive): ?>
        <div class="tile tile-wide scene scene-blue">
          <span class="tile-caption"><strong>No dives yet</strong><span>Log or import your first dive to see it here.</span></span>
        </div>
      <?php else: ?>
        <div class="grid-media">
          <a class="tile scene <?= e(scene_class($latestDive['id'])) ?>" href="<?= e(app_url('dives/' . $latestDive['id'])) ?>" style="aspect-ratio:auto;min-height:190px;">
            <?php if ($latestDivePhoto): ?><img src="<?= e(app_url('media/' . $latestDivePhoto . '/thumb')) ?>" alt=""><?php endif; ?>
            <span class="tile-caption">
              <strong><?= e($latestDive['site_name']) ?><?= $latestDive['country'] ? ' — ' . e($latestDive['country']) : '' ?></strong>
              <span><?= e($fmtDate($latestDive['dive_date'])) ?></span>
            </span>
          </a>
          <div class="metric-list">
            <div><?= icon('gauge') ?> Depth <strong><?= $latestDiveDepth !== null ? e((string) $latestDiveDepth) . ' ' . e($depthLabel) : '—' ?></strong></div>
            <div><?= icon('clock') ?> Duration <strong><?= $latestDive['duration_minutes'] !== null ? (int) $latestDive['duration_minutes'] . ' min' : '—' ?></strong></div>
            <div><?= icon('wave') ?> Visibility <strong><?= $latestDiveVisibility !== null ? e((string) $latestDiveVisibility) . ' ' . e($depthLabel) : '—' ?></strong></div>
            <div><a href="<?= e(app_url('dives/' . $latestDive['id'])) ?>">View dive &rarr;</a></div>
          </div>
        </div>
      <?php endif; ?>
    </div>

    <div class="card">
      <div class="section-label">
        <span>Dive activity</span>
        <?php if (count($years) > 1): ?>
          <form method="get" action="<?= e(app_url('dashboard')) ?>" style="margin:0;">
            <label for="year" class="screen-reader-text" style="position:absolute;left:-9999px;">Year</label>
            <select id="year" name="year" onchange="this.form.submit()" style="width:auto;padding:5px 10px;font-size:0.8rem;">
              <?php foreach ($years as $y): ?>
                <option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option>
              <?php endforeach; ?>
            </select>
          </form>
        <?php else: ?>
          <span class="muted" style="letter-spacing:0;text-transform:none;"><?= (int) $year ?></span>
        <?php endif; ?>
      </div>
      <div class="bar-chart" role="img" aria-label="Dives per month in <?= (int) $year ?>">
        <?php foreach ($perMonth as $m => $count): ?>
          <div class="bar-col<?= $count === 0 ? ' is-empty' : '' ?>" title="<?= e($monthNames[$m - 1]) ?>: <?= $count ?> dive<?= $count === 1 ? '' : 's' ?>">
            <div class="bar" style="height: <?= $count === 0 ? 2 : max(4, round($count / $maxMonth * 100)) ?>%;"></div>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="bar-labels"><?php foreach ($monthNames as $mn): ?><span><?= $mn ?></span><?php endforeach; ?></div>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($trip && module_on('trip.planning')): ?>
    <a class="card" href="<?= e(app_url('trips/' . $trip['id'])) ?>" style="display:flex;gap:var(--space-3);align-items:center;flex-wrap:wrap;">
      <span class="trip-thumb scene <?= e(scene_class('trip' . $trip['id'])) ?>" style="width:120px;height:80px;">
        <?php if ($tripPhoto): ?><img src="<?= e(app_url('media/' . $tripPhoto . '/thumb')) ?>" alt=""><?php endif; ?>
      </span>
      <span style="flex:1;min-width:200px;">
        <span class="section-label" style="margin-bottom:4px;">Next expedition</span>
        <strong style="display:block;font-size:1.1rem;"><?= e($trip['name']) ?></strong>
        <span class="muted"><?= e($trip['destination'] ?? '') ?><?= $trip['start_date'] ? ' &middot; ' . e($fmtDate($trip['start_date'])) : ' &middot; Dates not set' ?></span>
      </span>
      <span class="badge badge-planned"><?= e($trip['status']) ?></span>
    </a>
  <?php endif; ?>

  <?php
  $quick = array_filter([
      ['dives/create', 'plus', 'Log dive'],
      ['dive-sites', 'pin', 'Dive sites'],
      ['species', 'fish', 'Species'],
      ['trips', 'plane', 'Trips'],
      ['journal', 'book', 'Journal'],
      ['statistics', 'chart', 'Statistics'],
  ], static fn ($q) => module_on(nav_modules()[$q[0]] ?? 'dive.logging'));
  ?>
  <?php if ($quick): ?>
  <div class="card">
    <h2 class="section-label">Quick access</h2>
    <div class="quick-grid">
      <?php foreach ($quick as [$path, $iconName, $label]): ?>
        <a class="quick-tile" href="<?= e(app_url($path)) ?>"><?= icon($iconName) ?><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
</div>
