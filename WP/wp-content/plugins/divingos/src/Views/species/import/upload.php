<div class="stack">
  <div class="page-head">
    <div>
      <h1><?= icon('upload') ?> Import species</h1>
      <p class="page-sub">Add fish, corals and other marine life in bulk. You'll review everything before it's added.</p>
    </div>
    <div class="page-actions">
      <a href="<?= e(app_url('species')) ?>" class="btn btn-secondary">&larr; Marine life</a>
    </div>
  </div>

  <?php if (!empty($error)): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
  <?php endif; ?>

  <div class="layout-aside">
    <div class="card">
      <form method="post" action="<?= e(app_url('species/import')) ?>" enctype="multipart/form-data" class="stack-sm">
        <?= csrf_field() ?>
        <h2 class="section-label"><?= icon('upload') ?> Upload a spreadsheet</h2>
        <div class="form-group">
          <label for="import_file">Species file (.csv, up to 5 MB)</label>
          <input type="file" id="import_file" name="import_file" accept=".csv,.tsv,.txt">
        </div>
        <h2 class="section-label" style="margin-top:var(--space-3);"><?= icon('list') ?> …or paste a list</h2>
        <div class="form-group">
          <label for="pasted">One species per line, or a spreadsheet copied with its header row</label>
          <textarea id="pasted" name="pasted" rows="8" placeholder="Potato bass&#10;Whip coral&#10;Leopard whipray&#10;Sea fan"></textarea>
        </div>
        <button type="submit" class="btn btn-primary">Review species</button>
      </form>
    </div>

    <aside class="stack">
      <div class="card">
        <h2 class="section-label"><?= icon('list') ?> Spreadsheet columns</h2>
        <p class="muted" style="font-size:.9rem;">One species per row. Only <strong>common_name</strong> (or <strong>name</strong>) is required.</p>
        <p class="muted" style="font-size:.9rem;">Also: scientific_name, category, family, group, description, habitat, depth_min_m, depth_max_m (or depth like <code>5-30</code>), distribution, identification_notes, similar_species, typical_encounter_info, conservation_status, difficulty, aliases, wanted, dive_sites, notes.</p>
        <a href="<?= e(app_url('species/import/template.csv')) ?>" class="btn btn-sm btn-secondary"><?= icon('upload') ?> Download template</a>
      </div>
      <div class="card">
        <h2 class="section-label"><?= icon('star') ?> Categories</h2>
        <p class="muted" style="font-size:.9rem;">Fish, Shark, Ray, Turtle, Mammal, Cephalopod, Crustacean, Mollusc, <strong>Coral</strong>, Flora or Other.</p>
        <p class="muted mb-0" style="font-size:.9rem;"><strong>Coral</strong> covers hard and soft corals, sea fans, whip corals, black corals and anemones; "hard coral" or "sea fan" in the category column works too. Leave category blank and it's guessed from the name.</p>
      </div>
      <div class="card">
        <h2 class="section-label"><?= icon('pin') ?> Extras</h2>
        <p class="muted mb-0" style="font-size:.9rem;"><strong>aliases</strong>: other names, separated by semicolons. <strong>wanted</strong>: yes to add to your wanted list. <strong>dive_sites</strong>: your sites where it's found, with how likely: <code>Doodles Reef | Common; Anchor Reef | Rare</code>.</p>
      </div>
    </aside>
  </div>
</div>
