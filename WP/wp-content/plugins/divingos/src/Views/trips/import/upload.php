<div class="stack">
  <div class="page-head">
    <div>
      <h1><?= icon('upload') ?> Import a trip plan</h1>
      <p class="page-sub"><?= $trip ? 'Add planning details to <strong>' . e($trip['name']) . '</strong>.' : 'Turn a filled-in planning template into a trip.' ?> You'll review everything before it's saved.</p>
    </div>
    <div class="page-actions">
      <a href="<?= e($trip ? app_url('trips/' . $trip['id']) : app_url('trips')) ?>" class="btn btn-secondary">&larr; <?= $trip ? 'Back to trip' : 'Trips' ?></a>
    </div>
  </div>

  <?php if (!empty($error)): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
  <?php endif; ?>

  <div class="layout-aside">
    <div class="card">
      <form method="post" action="<?= e(app_url('trips/import')) ?>" enctype="multipart/form-data" class="stack-sm">
        <?= csrf_field() ?>
        <?php if ($trip): ?><input type="hidden" name="trip_id" value="<?= (int) $trip['id'] ?>"><?php endif; ?>
        <h2 class="section-label"><?= icon('list') ?> Paste your plan</h2>
        <div class="form-group">
          <label for="pasted">The filled-in template, or notes in the same "Field: value" style</label>
          <textarea id="pasted" name="pasted" rows="16" placeholder="## 1. Overview&#10;- Trip name: Ponta do Ouro, December 2026&#10;- Start date: 2026-12-18&#10;- End date: 2026-12-27&#10;- Destination: Ponta do Ouro&#10;- Country: Mozambique&#10;&#10;## 8. Budget&#10;| Category | Planned |&#10;| Flights | 0 |&#10;| Diving | 9500 |"><?= e($pasted ?? '') ?></textarea>
        </div>
        <h2 class="section-label" style="margin-top:var(--space-2);"><?= icon('upload') ?> …or upload it</h2>
        <div class="form-group">
          <input type="file" id="import_file" name="import_file" accept=".md,.txt,.markdown">
        </div>
        <button type="submit" class="btn btn-primary">Review plan</button>
      </form>
    </div>

    <aside class="stack">
      <div class="card">
        <h2 class="section-label"><?= icon('list') ?> The template</h2>
        <p class="muted" style="font-size:.9rem;">Twelve sections that match the Trip Planner: overview, destination options, dive sites, accommodation, travel, requirements, insurance and documents, budget, gear, packing, extra checklist steps and the after-trip debrief.</p>
        <p class="muted" style="font-size:.9rem;">Fill in what you know and leave the rest blank. You can also give it to ChatGPT with your trip details and paste the answer here.</p>
        <a href="<?= e(app_url('trips/import/template.md')) ?>" class="btn btn-sm btn-secondary"><?= icon('upload') ?> Download template</a>
      </div>
      <div class="card">
        <h2 class="section-label"><?= icon('target') ?> Good to know</h2>
        <p class="muted mb-0" style="font-size:.9rem;">Dates as 2026-12-18 or 18 December 2026. Money in rand: "R 6 819,79" and "6819.79" both work. Ratings are 1–10. Gear you own is matched to your Equipment list by name. Importing into an existing trip only fills in empty fields and adds items it doesn't already have.</p>
      </div>
    </aside>
  </div>
</div>
