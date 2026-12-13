<?php
$fmt = static fn ($value, string $suffix = '') => $value === null ? '—' : e((string) $value) . $suffix;
$t = $stats['totals'];
?>
<?php
$total = (int) $t['total_dives'];
$milestone = 25;
foreach ([25, 50, 100, 200, 300, 500, 750, 1000, 1500, 2000, 5000] as $m) {
    if ($total < $m) { $milestone = $m; break; }
    $milestone = $m;
}
$circ = 2 * M_PI * 70;
$arc = $circ * 0.75;
$filled = $arc * min(1, $milestone > 0 ? $total / $milestone : 0);
$hours = intdiv((int) $t['total_bottom_time_minutes'], 60);
$mins = (int) $t['total_bottom_time_minutes'] % 60;

// Depth progression polyline (deeper dives sit lower, like a dive profile).
$points = '';
$area = '';
if (count($depths) > 1) {
    $maxDepth = max(array_map(static fn ($d) => (float) $d['depth'], $depths)) ?: 1;
    $n = count($depths) - 1;
    $coords = [];
    foreach ($depths as $i => $d) {
        $coords[] = round($i / $n * 600, 1) . ',' . round(8 + ((float) $d['depth'] / $maxDepth) * 120, 1);
    }
    $points = implode(' ', $coords);
    $area = '0,0 ' . $points . ' 600,0';
}
$perYear = array_reverse($stats['dives_per_year']);
$maxYear = max(1, ...array_map(static fn ($r) => (int) $r['dive_count'], $perYear ?: [['dive_count' => 1]]));
$maxSite = max(1, ...array_map(static fn ($r) => (int) $r['dive_count'], $stats['dives_per_site'] ?: [['dive_count' => 1]]));
?>
<div class="stack">
  <div class="page-head">
    <div><h1><?= icon('chart') ?> Progress</h1><p class="page-sub">Track your diving journey</p></div>
  </div>

  <?= \DivingOS\Core\Http\View::render('progress/_tabs', ['active' => 'statistics'], null) ?>

  <div class="card">
    <div class="grid-2" style="grid-template-columns:minmax(0,2fr) minmax(0,3fr);align-items:center;">
      <div class="text-center">
        <div class="ring" role="img" aria-label="<?= $total ?> dives logged, next milestone <?= $milestone ?>">
          <svg viewBox="0 0 170 170" aria-hidden="true">
            <defs><linearGradient id="ringGradient" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#4fd1ff"/><stop offset="1" stop-color="#8a5cff"/></linearGradient></defs>
            <circle class="ring-track" cx="85" cy="85" r="70" fill="none" stroke-width="12" stroke-linecap="round" stroke-dasharray="<?= round($arc, 1) ?> <?= round($circ, 1) ?>"/>
            <circle class="ring-value" cx="85" cy="85" r="70" fill="none" stroke-width="12" stroke-linecap="round" stroke-dasharray="<?= round($filled, 1) ?> <?= round($circ, 1) ?>"/>
          </svg>
          <div class="ring-label"><strong><?= $total ?></strong><span>Total dives</span></div>
        </div>
        <p class="muted mb-0" style="margin:8px auto 0;font-size:.85rem;"><?= max(0, $milestone - $total) ?> to go until <?= $milestone ?> dives</p>
      </div>
      <div class="metric-list">
        <div><?= icon('gauge') ?> Max depth <strong><?= $fmt($t['max_depth_display'], ' ' . $t['depth_label']) ?></strong></div>
        <div><?= icon('wave') ?> Avg depth <strong><?= $fmt($t['avg_depth_display'] !== null ? round($t['avg_depth_display'], 1) : null, ' ' . $t['depth_label']) ?></strong></div>
        <div><?= icon('clock') ?> Bottom time <strong><?= $hours ?>h <?= $mins ?>m</strong></div>
        <div><?= icon('pin') ?> Sites visited <strong><?= (int) $stats['sites_visited'] ?></strong></div>
        <div><?= icon('compass') ?> Countries <strong><?= (int) $stats['countries_visited'] ?></strong></div>
        <div><?= icon('fish') ?> Species seen <strong><?= (int) $stats['species_seen'] ?></strong></div>
        <?php if ($stats['average_dive_cost'] !== null): ?><div><?= icon('list') ?> Avg. cost per dive <strong><?= number_format($stats['average_dive_cost'], 2) ?></strong></div><?php endif; ?>
      </div>
    </div>

    <h2 class="section-label" style="margin-top:var(--space-4);">Depth progression <span class="muted" style="letter-spacing:0;text-transform:none;">last <?= count($depths) ?> dives</span></h2>
    <?php if ($points === ''): ?>
      <p class="muted mb-0">Log a few dives with a max depth to see your depth progression.</p>
    <?php else: ?>
      <svg viewBox="0 0 600 136" preserveAspectRatio="none" style="width:100%;height:150px;display:block;" role="img" aria-label="Max depth of your last <?= count($depths) ?> dives">
        <defs><linearGradient id="depthFill" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#7d6cff" stop-opacity=".05"/><stop offset="1" stop-color="#7d6cff" stop-opacity=".45"/></linearGradient></defs>
        <polygon points="<?= $area ?>" fill="url(#depthFill)"/>
        <polyline points="<?= $points ?>" fill="none" stroke="#a99fff" stroke-width="2" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>
      </svg>
      <div class="row muted" style="justify-content:space-between;font-size:.75rem;margin-top:4px;">
        <span><?= e(date('M Y', strtotime($depths[0]['date']))) ?></span>
        <span>Deeper dives sit lower</span>
        <span><?= e(date('M Y', strtotime($depths[count($depths) - 1]['date']))) ?></span>
      </div>
    <?php endif; ?>
  </div>

  <div class="grid-2">
    <a class="card" href="<?= $stats['deepest_dive'] ? e(app_url('dives/' . $stats['deepest_dive']['id'])) : '#' ?>">
      <h2 class="section-label">Deepest dive</h2>
      <?php if ($stats['deepest_dive'] === null): ?>
        <p class="muted mb-0">No dives logged yet.</p>
      <?php else: ?>
        <div class="stat-tile" style="box-shadow:none;background:none;border:none;padding:0;"><?= icon('gauge') ?><div><div class="value"><?= e((string) $stats['deepest_dive']['max_depth_display']) ?><small><?= e($stats['deepest_dive']['depth_label']) ?></small></div><div class="label">Dive #<?= e((string) ($stats['deepest_dive']['dive_number'] ?? $stats['deepest_dive']['id'])) ?> &middot; <?= e(date('j M Y', strtotime($stats['deepest_dive']['dive_date']))) ?></div></div></div>
      <?php endif; ?>
    </a>
    <a class="card" href="<?= $stats['longest_dive'] ? e(app_url('dives/' . $stats['longest_dive']['id'])) : '#' ?>">
      <h2 class="section-label">Longest dive</h2>
      <?php if ($stats['longest_dive'] === null): ?>
        <p class="muted mb-0">No dives logged yet.</p>
      <?php else: ?>
        <div class="stat-tile" style="box-shadow:none;background:none;border:none;padding:0;"><?= icon('clock') ?><div><div class="value"><?= (int) $stats['longest_dive']['duration_minutes'] ?><small>min</small></div><div class="label">Dive #<?= e((string) ($stats['longest_dive']['dive_number'] ?? $stats['longest_dive']['id'])) ?> &middot; <?= e(date('j M Y', strtotime($stats['longest_dive']['dive_date']))) ?></div></div></div>
      <?php endif; ?>
    </a>
  </div>

  <div class="grid-2">
    <div class="card">
      <h2 class="section-label">Dives per year</h2>
      <?php if (empty($perYear)): ?>
        <p class="muted mb-0">No dives logged yet.</p>
      <?php else: ?>
        <div class="bar-chart" style="height:160px;">
          <?php foreach ($perYear as $row): ?>
            <div class="bar-col" title="<?= e((string) $row['year']) ?>: <?= (int) $row['dive_count'] ?> dives"><div class="bar" style="height:<?= max(4, round((int) $row['dive_count'] / $maxYear * 100)) ?>%;"></div></div>
          <?php endforeach; ?>
        </div>
        <div class="bar-labels"><?php foreach ($perYear as $row): ?><span><?= e((string) $row['year']) ?></span><?php endforeach; ?></div>
      <?php endif; ?>
    </div>
    <div class="card">
      <h2 class="section-label">Top locations</h2>
      <?php if (empty($stats['dives_per_site'])): ?>
        <p class="muted mb-0">No dives logged yet.</p>
      <?php else: ?>
        <div class="stack-sm">
          <?php foreach ($stats['dives_per_site'] as $row): ?>
            <div>
              <div class="row" style="justify-content:space-between;font-size:.85rem;gap:8px;"><span><?= e($row['site_name']) ?></span><span class="muted"><?= (int) $row['dive_count'] ?></span></div>
              <div class="progress" style="margin-top:4px;"><span style="width:<?= round((int) $row['dive_count'] / $maxSite * 100) ?>%;"></span></div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="card">
    <h2 class="section-label">Equipment usage (top 10)</h2>
    <?php if (empty($stats['equipment_usage'])): ?>
      <p class="muted">No equipment logged yet.</p>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Item</th><th>Dives used on</th></tr></thead>
        <tbody>
          <?php foreach ($stats['equipment_usage'] as $row): ?>
            <tr><td><?= e($row['label']) ?></td><td><?= (int) $row['dive_count'] ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2 class="section-label">SAC/RMV trend</h2>
    <?php if (empty($stats['sac_trend'])): ?>
      <p class="muted">Not enough data — SAC needs cylinder size, start/end pressure, average depth and duration logged (metric cylinders only).</p>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Dive</th><th>Date</th><th>SAC (L/min)</th></tr></thead>
        <tbody>
          <?php foreach ($stats['sac_trend'] as $row): ?>
            <tr>
              <td><a href="<?= e(app_url('dives/' . $row['dive_id'])) ?>">#<?= e((string) ($row['dive_number'] ?? $row['dive_id'])) ?></a></td>
              <td><?= e($row['dive_date']) ?></td>
              <td><span class="readout"><?= e((string) $row['sac_lpm']) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>
  </div>

  <div class="row">
    <?php if (module_on('certifications')): ?>
    <div class="card" style="flex:1;">
      <h2 class="section-label">Certification progress</h2>
      <div class="stat-row">
        <div class="stat-tile"><div class="value"><?= (int) $stats['certification_progress']['Valid'] ?></div><div class="label">Valid</div></div>
        <div class="stat-tile"><div class="value"><?= (int) $stats['certification_progress']['Expiring soon'] ?></div><div class="label">Expiring soon</div></div>
        <div class="stat-tile"><div class="value"><?= (int) $stats['certification_progress']['Expired'] ?></div><div class="label">Expired</div></div>
        <div class="stat-tile"><div class="value"><?= (int) $stats['certification_progress']['No expiry'] ?></div><div class="label">No expiry</div></div>
      </div>
      <?php if (module_on('certifications')): ?><a href="<?= e(app_url('certifications')) ?>" class="btn btn-sm btn-secondary" style="margin-top:var(--space-3);">View certifications</a><?php endif; ?>
    </div>
    <?php endif; ?>
    <?php if (module_on('goals')): ?>
    <div class="card" style="flex:1;">
      <h2 class="section-label">Goal progress</h2>
      <div class="stat-row">
        <div class="stat-tile"><div class="value"><?= (int) $stats['goal_progress']['achieved'] ?></div><div class="label">Achieved</div></div>
        <div class="stat-tile"><div class="value"><?= (int) $stats['goal_progress']['in_progress'] ?></div><div class="label">In progress</div></div>
        <div class="stat-tile"><div class="value"><?= (int) $stats['goal_progress']['abandoned'] ?></div><div class="label">Abandoned</div></div>
      </div>
      <?php if (module_on('goals')): ?><a href="<?= e(app_url('goals')) ?>" class="btn btn-sm btn-secondary" style="margin-top:var(--space-3);">View goals</a><?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
</div>
