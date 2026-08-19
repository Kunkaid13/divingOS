<?php
use DivingOS\Core\Http\View;

$fmt = static fn ($value, string $suffix = '') => $value === null || $value === '' ? '—' : e((string) $value) . $suffix;
// A measured/computed figure gets the dive-computer "readout" treatment (see base.css .readout) — never free text.
$reading = static fn ($value, string $suffix = '') => $value === null || $value === '' ? '—' : '<span class="readout">' . e((string) $value) . $suffix . '</span>';
?>
<div class="stack">
  <div class="row" style="justify-content:space-between;align-items:center;">
    <div>
      <h1 class="mt-0">
        Dive <?= $dive['dive_number'] !== null ? '#' . e((string) $dive['dive_number']) : '' ?> —
        <?php if (!empty($dive['dive_site_id'])): ?>
          <a href="<?= e(app_url('dive-sites/' . $dive['dive_site_id'])) ?>"><?= e($dive['dive_site_name']) ?></a>
        <?php else: ?>
          <?= e($dive['dive_site_name']) ?>
        <?php endif; ?>
      </h1>
      <?php if ($trip): ?>
        <p class="muted" style="margin:0;">Part of <a href="<?= e(app_url('trips/' . $trip['id'])) ?>"><?= e($trip['name']) ?></a></p>
      <?php endif; ?>
    </div>
    <div class="row">
      <a href="<?= e(app_url('dives/' . $dive['id'] . '/edit')) ?>" class="btn btn-secondary">Edit</a>
      <form method="post" action="<?= e(app_url('dives/' . $dive['id'] . '/delete')) ?>" onsubmit="return confirm('Delete this dive? This cannot be undone.');" style="margin:0;">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-secondary" style="color:var(--color-danger);">Delete</button>
      </form>
    </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Basic information</h2>
    <table>
      <tr><th>Date</th><td><?= $fmt($dive['dive_date']) ?></td><th>Time</th><td><?= $fmt($dive['start_time']) ?> &ndash; <?= $fmt($dive['end_time']) ?></td></tr>
      <tr><th>Duration</th><td><?= $reading($dive['duration_minutes'], ' min') ?></td><th>Access</th><td><?= $fmt(ucfirst($dive['access_type'] ?? '')) ?></td></tr>
      <tr><th>Entry method</th><td><?= $fmt($dive['entry_method']) ?></td><th>Dive type</th><td><?= $fmt($dive['dive_type']) ?></td></tr>
      <tr><th>Buddy</th><td colspan="3"><?= $fmt($dive['buddy']) ?></td></tr>
      <?php if ($dive['moon']): ?>
        <tr><th>Moon phase</th><td colspan="3"><?= e($dive['moon']['phase']) ?> (<?= (int) $dive['moon']['illumination_percent'] ?>% illuminated)</td></tr>
      <?php endif; ?>
    </table>
  </div>

  <div class="card">
    <h2 class="mt-0">Conditions</h2>
    <table>
      <tr><th>Max depth</th><td><?= $reading($dive['max_depth_display'], ' ' . $dive['depth_label']) ?></td><th>Avg depth</th><td><?= $reading($dive['avg_depth_display'], ' ' . $dive['depth_label']) ?></td></tr>
      <tr><th>Water temp</th><td><?= $reading($dive['water_temp_display'], ' ' . $dive['temp_label']) ?></td><th>Air temp</th><td><?= $reading($dive['air_temp_display'], ' ' . $dive['temp_label']) ?></td></tr>
      <tr><th>Visibility</th><td><?= $reading($dive['visibility_display'], ' ' . $dive['depth_label']) ?></td><th>Current</th><td><?= $fmt($dive['current']) ?></td></tr>
      <tr><th>Swell</th><td><?= $fmt($dive['swell']) ?></td><th>Tide</th><td><?= $fmt($dive['tide']) ?></td></tr>
      <tr><th>Surface</th><td><?= $fmt($dive['surface_conditions']) ?></td><th>Weather</th><td><?= $fmt($dive['weather']) ?></td></tr>
    </table>
  </div>

  <div class="card">
    <h2 class="mt-0">Gas &amp; cylinder</h2>
    <table>
      <tr><th>Gas</th><td><?= $fmt($dive['gas_type']) ?></td><th>Nitrox %</th><td><?= $reading($dive['nitrox_percentage'], '%') ?></td></tr>
      <tr><th>Cylinder</th><td><?= $dive['cylinder_size'] !== null ? $reading($dive['cylinder_size'], ' ' . ($dive['cylinder_unit'] === 'cuft' ? 'cu ft' : 'L')) : '—' ?></td><th>PPO2</th><td><?= $reading($dive['ppo2']) ?></td></tr>
      <tr><th>Start pressure</th><td><?= $reading($dive['start_pressure_display'], ' ' . $dive['pressure_label']) ?></td><th>End pressure</th><td><?= $reading($dive['end_pressure_display'], ' ' . $dive['pressure_label']) ?></td></tr>
      <tr><th>SAC/RMV</th><td colspan="3"><?= $dive['sac_lpm'] !== null ? '<span class="readout" style="font-size:1.05em;">' . e((string) $dive['sac_lpm']) . ' L/min</span>' : '<span class="muted">Not enough data to calculate</span>' ?></td></tr>
    </table>
  </div>

  <?php if (!empty($dive['notes'])): ?>
    <div class="card">
      <h2 class="mt-0">Notes</h2>
      <p style="white-space:pre-wrap;"><?= e($dive['notes']) ?></p>
    </div>
  <?php endif; ?>

  <?php if (!empty($equipmentUsed)): ?>
    <div class="card">
      <h2 class="mt-0">Equipment used</h2>
      <ul>
        <?php foreach ($equipmentUsed as $eq): ?>
          <li><a href="<?= e(app_url('equipment/' . $eq['id'])) ?>"><?= e(trim(($eq['manufacturer'] ?? '') . ' ' . ($eq['model'] ?? '') . ' — ' . $eq['equipment_type'])) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <?php if (!empty($speciesSeen)): ?>
    <div class="card">
      <h2 class="mt-0">Species seen</h2>
      <ul>
        <?php foreach ($speciesSeen as $sp): ?>
          <li><a href="<?= e(app_url('species/' . $sp['id'])) ?>"><?= e($sp['common_name']) ?></a><?= $sp['scientific_name'] ? ' <em class="muted">(' . e($sp['scientific_name']) . ')</em>' : '' ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <div class="card">
    <div class="row" style="justify-content:space-between;align-items:center;">
      <h2 class="mt-0">Journal entries</h2>
      <a href="<?= e(app_url('journal/create?dive_id=' . $dive['id'])) ?>" class="btn btn-sm btn-secondary">Write one</a>
    </div>
    <?php if (empty($journalEntries)): ?>
      <p class="muted">No journal entries about this dive yet.</p>
    <?php else: ?>
      <ul>
        <?php foreach ($journalEntries as $entry): ?>
          <li><a href="<?= e(app_url('journal/' . $entry['id'])) ?>"><?= e($entry['title']) ?></a> <span class="badge badge-<?= $entry['visibility'] === 'private' ? 'planned' : 'active' ?>"><?= e(ucfirst($entry['visibility'])) ?></span></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2 class="mt-0">Photos &amp; videos</h2>
    <?php $redirectTo = 'dives/' . $dive['id']; ?>
    <?= View::render('media/_upload_form', ['redirectTo' => $redirectTo, 'entityType' => 'dive', 'entityId' => $dive['id']], null) ?>
    <?= View::render('media/_grid', ['items' => $media, 'redirectTo' => $redirectTo], null) ?>
  </div>

  <a href="<?= e(app_url('dives')) ?>" class="btn btn-secondary">&larr; Back to Dive Log</a>
</div>
