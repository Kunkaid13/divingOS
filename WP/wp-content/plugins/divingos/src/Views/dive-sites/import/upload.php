<div class="stack">
  <div class="page-head">
    <div>
      <h1><?= icon('upload') ?> Import dive sites</h1>
      <p class="page-sub">Add many sites at once from a spreadsheet or a map file. You'll review everything before it's added.</p>
    </div>
    <div class="page-actions">
      <a href="<?= e(app_url('dive-sites')) ?>" class="btn btn-secondary">&larr; Dive sites</a>
    </div>
  </div>

  <?php if (!empty($error)): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
  <?php endif; ?>

  <div class="layout-aside">
    <div class="card">
      <h2 class="section-label"><?= icon('upload') ?> Upload a file</h2>
      <form method="post" action="<?= e(app_url('dive-sites/import')) ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="form-group">
          <label for="import_file">Sites file (.csv, .gpx or .kml, up to 5 MB)</label>
          <input type="file" id="import_file" name="import_file" accept=".csv,.tsv,.txt,.gpx,.kml" required>
        </div>
        <button type="submit" class="btn btn-primary">Upload &amp; review</button>
      </form>
    </div>

    <aside class="stack">
      <div class="card">
        <h2 class="section-label"><?= icon('list') ?> Spreadsheet (CSV)</h2>
        <p class="muted" style="font-size:.9rem;">One site per row. Only <strong>name</strong> is required. Save from Excel or Google Sheets as CSV.</p>
        <p class="muted" style="font-size:.9rem;">Columns: name, latitude, longitude, country, region, site_type, water_body_type, typical_depth_m, description, access_info, hazards, conditions_notes, notes, species.</p>
        <p class="muted" style="font-size:.9rem;"><strong>species</strong> lists the marine life found there, separated by semicolons, optionally with how likely: <code>Potato bass | Common; Leopard whipray | Occasional</code> (Common, Occasional, Rare or Seasonal).</p>
        <a href="<?= e(app_url('dive-sites/import/template.csv')) ?>" class="btn btn-sm btn-secondary"><?= icon('upload') ?> Download template</a>
      </div>
      <div class="card">
        <h2 class="section-label"><?= icon('map') ?> Map files</h2>
        <p class="muted mb-0" style="font-size:.9rem;"><strong>KML</strong> from Google My Maps (⋮ → Export to KML, tick "Export to a .KML file") or Google Earth. Each pin becomes a site, and the layer's table columns are read too.</p>
        <p class="muted mb-0" style="font-size:.9rem;margin-top:var(--space-2);"><strong>GPX</strong> waypoints from a GPS, dive computer app or Navionics.</p>
      </div>
    </aside>
  </div>
</div>
