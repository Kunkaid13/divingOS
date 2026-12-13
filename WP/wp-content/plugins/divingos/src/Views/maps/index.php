<div class="stack">
  <div class="page-head">
    <div><h1><?= icon('map') ?> Map</h1><p class="page-sub">Every dive site you have pinned</p></div>
  </div>

  <div class="stat-row">
    <div class="stat-tile"><div class="value"><?= (int) $stats['sites'] ?></div><div class="label">Sites</div></div>
    <div class="stat-tile"><div class="value"><?= (int) $stats['dives'] ?></div><div class="label">Dives logged</div></div>
    <div class="stat-tile"><div class="value"><?= (int) $stats['countries'] ?></div><div class="label">Countries</div></div>
  </div>

  <link rel="stylesheet" href="<?= e(asset('vendor/leaflet/leaflet.css')) ?>">
  <div id="global-map" style="height:480px;border-radius:var(--radius-md);overflow:hidden;" class="card"></div>

  <?php if (empty($sites)): ?>
    <p class="muted">No dive sites with GPS coordinates yet. <a href="<?= e(app_url('dive-sites/create')) ?>">Add one</a> to see it here.</p>
  <?php endif; ?>

  <script src="<?= e(asset('vendor/leaflet/leaflet.js')) ?>"></script>
  <script src="<?= e(asset('js/map.js')) ?>"></script>
  <script>
    var markers = <?= json_encode(array_map(static function (array $s) {
        return [
            'lat' => (float) $s['latitude'],
            'lng' => (float) $s['longitude'],
            'popupHtml' => '<a href="' . app_url('dive-sites/' . $s['id']) . '">' . e($s['name']) . '</a>'
                . ($s['dive_count'] > 0 ? '<br>' . (int) $s['dive_count'] . ' dive(s)' : '<br><em>not yet dived</em>'),
        ];
    }, $sites)) ?>;

    DivingOS.initMap('global-map', {
      tileUrlTemplate: <?= json_encode($tileUrlTemplate) ?>,
      attribution: <?= json_encode($attribution) ?>,
      maxZoom: <?= (int) $maxZoom ?>
    }, markers, { defaultCenter: [10, 20], defaultZoom: 2 });
  </script>
</div>
