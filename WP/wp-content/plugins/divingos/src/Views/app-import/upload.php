<div class="stack">
  <div class="page-head">
    <div>
      <h1><?= icon('upload') ?> Phone app</h1>
      <p class="page-sub">Move your log, sites, trips, species and gear between this website and the divingOS app, in either direction.</p>
    </div>
    <div class="page-actions">
      <a href="<?= e(app_url('dives')) ?>" class="btn btn-secondary">&larr; Dive Log</a>
    </div>
  </div>

  <?php if (!empty($error)): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
  <?php endif; ?>

  <div class="grid-2">
    <div class="card stack-sm">
      <h2 class="section-label">From the phone to the website</h2>
      <form method="post" action="<?= e(app_url('app-import')) ?>" enctype="multipart/form-data" class="stack-sm">
        <?= csrf_field() ?>
        <div class="form-group">
          <label for="import_file">Export file from the app (.json)</label>
          <input type="file" id="import_file" name="import_file" accept=".json,application/json" required>
        </div>
        <button type="submit" class="btn btn-primary"><?= icon('upload') ?> Upload &amp; review</button>
      </form>
      <ol class="mb-0 muted" style="font-size:.9rem;padding-left:1.1rem;">
        <li>In the app, open the menu (⋮) and choose <strong>Export for the website</strong>.</li>
        <li>Save the file on the phone, or share it to yourself.</li>
        <li>Upload it here. You'll review everything before it's saved.</li>
      </ol>
    </div>

    <div class="card stack-sm">
      <h2 class="section-label">From the website to the phone</h2>
      <p class="muted mb-0" style="font-size:.9rem;">
        <?php foreach ($counts as $label => $n): ?><span style="white-space:nowrap;margin-right:12px;"><?= e($label) ?> <strong class="readout"><?= (int) $n ?></strong></span> <?php endforeach; ?>
      </p>
      <form method="post" action="<?= e(app_url('app-import/export')) ?>">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-primary"><?= icon('arrow-right') ?> Download the file for the phone</button>
      </form>
      <ol class="mb-0 muted" style="font-size:.9rem;padding-left:1.1rem;">
        <li>Open this page in the phone's browser and download the file, or download it here and send it to the phone.</li>
        <li>In the app, open the menu (⋮) and choose <strong>Import from the website</strong>.</li>
        <li>Choose the file. The app shows what will change before it's saved.</li>
      </ol>
      <p class="muted mb-0" style="font-size:.9rem;">Photos and friends stay on the website.</p>
    </div>
  </div>

  <div class="card">
    <h2 class="section-label"><?= icon('target') ?> Good to know</h2>
    <p class="muted mb-0" style="font-size:.9rem;">You can do this as often as you like: records that are already on the other side are updated, not added twice. Dives are recognised by date and start time. If you edited things in both places, import the phone's file here first, then take the website's file back to the phone. Nothing is ever deleted: something you delete on one side has to be deleted on the other too.</p>
  </div>
</div>
