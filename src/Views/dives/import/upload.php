<div class="stack">
  <div class="page-head">
    <div><h1><?= icon('upload') ?> Import dives</h1><p class="page-sub">Bring in your existing dive log from a supported app. Nothing is added to your logbook until you've reviewed what was found — this only reads and stages your file, it doesn't touch your dives yet.</p></div>
  </div>

  <?php if (!empty($error)): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
  <?php endif; ?>

  <?php if (!empty($_GET['imported'])): ?>
    <div class="alert alert-success">
      Import complete —
      <?= (int) ($_GET['dives_created'] ?? 0) ?> dive<?= ((int) ($_GET['dives_created'] ?? 0)) === 1 ? '' : 's' ?> added,
      <?= (int) ($_GET['sites_created'] ?? 0) ?> new site<?= ((int) ($_GET['sites_created'] ?? 0)) === 1 ? '' : 's' ?>,
      <?= (int) ($_GET['signatures_attached'] ?? 0) ?> signature<?= ((int) ($_GET['signatures_attached'] ?? 0)) === 1 ? '' : 's' ?> attached,
      <?= (int) ($_GET['photos_attached'] ?? 0) ?> photo<?= ((int) ($_GET['photos_attached'] ?? 0)) === 1 ? '' : 's' ?> attached
      <?php if ((int) ($_GET['dives_skipped'] ?? 0) > 0): ?>, <?= (int) $_GET['dives_skipped'] ?> already imported, skipped<?php endif; ?>.
    </div>
  <?php endif; ?>

  <div class="card">
    <h2 class="mt-0">From the divingOS phone app</h2>
    <p>Dives, sites, trips, species, gear, certifications and goals from your phone, in one file.</p>
    <a href="<?= e(app_url('app-import')) ?>" class="btn btn-secondary"><?= icon('upload') ?> Import from the phone app</a>
  </div>

  <div class="card">
    <h2 class="mt-0">From another logbook app</h2>
    <p>DiveMate — export your logbook from the app as a zip (Settings → Backup/Export). The zip should contain a <code>.ddb</code> database and, if you have them, your signature/photo files.</p>

    <form method="post" action="<?= e(app_url('dives/import')) ?>" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <div class="form-group">
        <label for="import_file">Export file (.zip or .ddb)</label>
        <input type="file" id="import_file" name="import_file" accept=".zip,.ddb" required>
      </div>
      <button type="submit" class="btn btn-primary">Upload &amp; review</button>
    </form>
  </div>
</div>
