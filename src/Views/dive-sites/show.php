<?php
use DivingOS\Core\Http\View;
use DivingOS\Services\Maps\MapProvider;

$fmt = static fn ($value, string $suffix = '') => $value === null || $value === '' ? '—' : e((string) $value) . $suffix;
$reading = static fn ($value, string $suffix = '') => $value === null || $value === '' ? '—' : '<span class="readout">' . e((string) $value) . $suffix . '</span>';
$provider = MapProvider::current();
$hasCoords = $site['latitude'] !== null && $site['longitude'] !== null;
?>
<div class="stack">
  <div class="row" style="justify-content:space-between;align-items:center;">
    <h1 class="mt-0"><?= $site['is_favourite'] ? '★ ' : '' ?><?= e($site['name']) ?></h1>
    <div class="row">
      <form method="post" action="<?= e(app_url('dive-sites/' . $site['id'] . '/favourite')) ?>" style="margin:0;">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-secondary"><?= $site['is_favourite'] ? 'Unfavourite' : 'Favourite' ?></button>
      </form>
      <a href="<?= e(app_url('dive-sites/' . $site['id'] . '/edit')) ?>" class="btn btn-secondary">Edit</a>
      <form method="post" action="<?= e(app_url('dive-sites/' . $site['id'] . '/delete')) ?>" onsubmit="return confirm('Delete this site? Dives logged here keep their record but lose the link.');" style="margin:0;">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-secondary" style="color:var(--color-danger);">Delete</button>
      </form>
    </div>
  </div>

  <?php if ($hasCoords): ?>
    <link rel="stylesheet" href="<?= e(asset('vendor/leaflet/leaflet.css')) ?>">
    <div id="site-map" style="height:280px;border-radius:var(--radius-md);overflow:hidden;"></div>
    <script src="<?= e(asset('vendor/leaflet/leaflet.js')) ?>"></script>
    <script src="<?= e(asset('js/map.js')) ?>"></script>
    <script>
      DivingOS.initMap('site-map', {
        tileUrlTemplate: <?= json_encode($provider->tileUrlTemplate()) ?>,
        attribution: <?= json_encode($provider->attribution()) ?>,
        maxZoom: <?= (int) $provider->maxZoom() ?>
      }, [{ lat: <?= (float) $site['latitude'] ?>, lng: <?= (float) $site['longitude'] ?>, popupHtml: <?= json_encode(e($site['name'])) ?> }]);
    </script>
  <?php endif; ?>

  <div class="card">
    <h2 class="mt-0">Site details</h2>
    <div class="table-scroll">
      <table>
      <tr><th>Type</th><td><?= $fmt($site['site_type']) ?></td><th>Typical depth</th><td><?= $reading($site['typical_depth_display'], ' ' . $site['depth_label']) ?></td></tr>
      <tr><th>Water body</th><td><?= $fmt($site['water_body_type']) ?></td><th>Country</th><td><?= $fmt($site['country']) ?></td></tr>
      <tr><th>Region</th><td colspan="3"><?= $fmt($site['region']) ?></td></tr>
      <tr><th>Coordinates</th><td colspan="3"><?= $hasCoords ? e($site['latitude']) . ', ' . e($site['longitude']) : '—' ?></td></tr>
    </table>
      </div>
    <?php if (!empty($site['description'])): ?>
      <p style="white-space:pre-wrap;"><?= e($site['description']) ?></p>
    <?php endif; ?>
  </div>

  <?= View::render('conditions/_card', ['conditions' => $conditions, 'weatherEnabled' => $weatherEnabled, 'tidesEnabled' => $tidesEnabled], null) ?>

  <?php if (!empty($site['access_info']) || !empty($site['hazards']) || !empty($site['conditions_notes'])): ?>
    <div class="card">
      <h2 class="mt-0">Access &amp; conditions</h2>
      <?php if (!empty($site['access_info'])): ?><p style="white-space:pre-wrap;"><strong>Access:</strong> <?= e($site['access_info']) ?></p><?php endif; ?>
      <?php if (!empty($site['hazards'])): ?><p style="white-space:pre-wrap;"><strong>Hazards:</strong> <?= e($site['hazards']) ?></p><?php endif; ?>
      <?php if (!empty($site['conditions_notes'])): ?><p style="white-space:pre-wrap;"><strong>Typical conditions:</strong> <?= e($site['conditions_notes']) ?></p><?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if (module_on('species.tracking')): ?>
    <?= View::render('dive-sites/_species', ['site' => $site, 'siteSpecies' => $siteSpecies, 'speciesOptions' => $speciesOptions, 'likelihoods' => $likelihoods], null) ?>
  <?php endif; ?>

  <?php if (!empty($site['notes'])): ?>
    <div class="card">
      <h2 class="mt-0">Your notes</h2>
      <p style="white-space:pre-wrap;"><?= e($site['notes']) ?></p>
    </div>
  <?php endif; ?>

  <div class="card">
    <h2 class="mt-0">Dives at this site (<?= count($dives) ?>)</h2>
    <?php if (empty($dives)): ?>
      <p class="muted">No dives logged here yet.</p>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>#</th><th>Date</th><th>Max depth</th><th>Duration</th></tr></thead>
        <tbody>
          <?php foreach ($dives as $d): ?>
            <tr>
              <td><?= module_link('dive.logging', 'dives/' . $d['id'], (string) ($d['dive_number'] ?? $d['id'])) ?></td>
              <td><?= e($d['dive_date']) ?></td>
              <td><?= $reading($d['max_depth_m'], ' m') ?></td>
              <td><?= $reading($d['duration_minutes'], ' min') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2 class="mt-0">Photos &amp; videos</h2>
    <?php $redirectTo = 'dive-sites/' . $site['id']; ?>
    <?= View::render('media/_upload_form', ['redirectTo' => $redirectTo, 'entityType' => 'dive_site', 'entityId' => $site['id']], null) ?>
    <?= View::render('media/_grid', ['items' => $media, 'redirectTo' => $redirectTo], null) ?>
  </div>

  <a href="<?= e(app_url('dive-sites')) ?>" class="btn btn-secondary">&larr; Back to Dive Sites</a>
</div>
