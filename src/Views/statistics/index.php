<?php
$fmt = static fn ($value, string $suffix = '') => $value === null ? '—' : e((string) $value) . $suffix;
$t = $stats['totals'];
?>
<div class="stack">
  <h1 class="mt-0">Statistics</h1>
  <p class="muted">Computed live from your dives, sites, equipment, certifications and goals — nothing here is a separately stored number.</p>

  <div class="card">
    <h2 class="mt-0">Totals</h2>
    <div class="row">
      <div class="stat-tile"><div class="value"><?= (int) $t['total_dives'] ?></div><div class="label">Total dives</div></div>
      <div class="stat-tile"><div class="value"><?= (int) $t['total_bottom_time_minutes'] ?></div><div class="label">Bottom time (min)</div></div>
      <div class="stat-tile"><div class="value"><?= $fmt($t['max_depth_display'], ' ' . $t['depth_label']) ?></div><div class="label">Max depth</div></div>
      <div class="stat-tile"><div class="value"><?= $fmt($t['avg_depth_display'] !== null ? round($t['avg_depth_display'], 1) : null, ' ' . $t['depth_label']) ?></div><div class="label">Average depth</div></div>
      <div class="stat-tile"><div class="value"><?= (int) $stats['sites_visited'] ?></div><div class="label">Sites visited</div></div>
      <div class="stat-tile"><div class="value"><?= (int) $stats['countries_visited'] ?></div><div class="label">Countries visited</div></div>
      <div class="stat-tile"><div class="value"><?= (int) $stats['species_seen'] ?></div><div class="label">Species seen</div></div>
      <div class="stat-tile"><div class="value"><?= $stats['average_dive_cost'] !== null ? number_format($stats['average_dive_cost'], 2) : '—' ?></div><div class="label">Avg. cost / dive</div></div>
    </div>
  </div>

  <div class="row">
    <div class="card" style="flex:1;">
      <h2 class="mt-0">Longest dive</h2>
      <?php if ($stats['longest_dive'] === null): ?>
        <p class="muted">No dives logged yet.</p>
      <?php else: ?>
        <p><a href="<?= e(app_url('dives/' . $stats['longest_dive']['id'])) ?>">Dive #<?= e((string) ($stats['longest_dive']['dive_number'] ?? $stats['longest_dive']['id'])) ?></a>
          — <span class="readout"><?= (int) $stats['longest_dive']['duration_minutes'] ?> min</span> on <?= e($stats['longest_dive']['dive_date']) ?></p>
      <?php endif; ?>
    </div>
    <div class="card" style="flex:1;">
      <h2 class="mt-0">Deepest dive</h2>
      <?php if ($stats['deepest_dive'] === null): ?>
        <p class="muted">No dives logged yet.</p>
      <?php else: ?>
        <p><a href="<?= e(app_url('dives/' . $stats['deepest_dive']['id'])) ?>">Dive #<?= e((string) ($stats['deepest_dive']['dive_number'] ?? $stats['deepest_dive']['id'])) ?></a>
          — <span class="readout"><?= e((string) $stats['deepest_dive']['max_depth_display']) ?> <?= e($stats['deepest_dive']['depth_label']) ?></span> on <?= e($stats['deepest_dive']['dive_date']) ?></p>
      <?php endif; ?>
    </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Dives per year</h2>
    <?php if (empty($stats['dives_per_year'])): ?>
      <p class="muted">No dives logged yet.</p>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Year</th><th>Dives</th></tr></thead>
        <tbody>
          <?php foreach ($stats['dives_per_year'] as $row): ?>
            <tr><td><?= e((string) $row['year']) ?></td><td><?= (int) $row['dive_count'] ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2 class="mt-0">Dives per location (top 10)</h2>
    <?php if (empty($stats['dives_per_site'])): ?>
      <p class="muted">No dives logged yet.</p>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Site</th><th>Dives</th></tr></thead>
        <tbody>
          <?php foreach ($stats['dives_per_site'] as $row): ?>
            <tr><td><?= e($row['site_name']) ?></td><td><?= (int) $row['dive_count'] ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2 class="mt-0">Equipment usage (top 10)</h2>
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
    <h2 class="mt-0">SAC/RMV trend</h2>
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
    <div class="card" style="flex:1;">
      <h2 class="mt-0">Certification progress</h2>
      <div class="row">
        <div class="stat-tile"><div class="value"><?= (int) $stats['certification_progress']['Valid'] ?></div><div class="label">Valid</div></div>
        <div class="stat-tile"><div class="value"><?= (int) $stats['certification_progress']['Expiring soon'] ?></div><div class="label">Expiring soon</div></div>
        <div class="stat-tile"><div class="value"><?= (int) $stats['certification_progress']['Expired'] ?></div><div class="label">Expired</div></div>
        <div class="stat-tile"><div class="value"><?= (int) $stats['certification_progress']['No expiry'] ?></div><div class="label">No expiry</div></div>
      </div>
      <a href="<?= e(app_url('certifications')) ?>" class="btn btn-sm btn-secondary" style="margin-top:var(--space-3);">View certifications</a>
    </div>
    <div class="card" style="flex:1;">
      <h2 class="mt-0">Goal progress</h2>
      <div class="row">
        <div class="stat-tile"><div class="value"><?= (int) $stats['goal_progress']['achieved'] ?></div><div class="label">Achieved</div></div>
        <div class="stat-tile"><div class="value"><?= (int) $stats['goal_progress']['in_progress'] ?></div><div class="label">In progress</div></div>
        <div class="stat-tile"><div class="value"><?= (int) $stats['goal_progress']['abandoned'] ?></div><div class="label">Abandoned</div></div>
      </div>
      <a href="<?= e(app_url('goals')) ?>" class="btn btn-sm btn-secondary" style="margin-top:var(--space-3);">View goals</a>
    </div>
  </div>
</div>
