<?php
use DivingOS\Core\Http\View;

$fmt = static fn ($value, string $suffix = '') => $value === null || $value === '' ? '—' : e((string) $value) . $suffix;
$depthRange = ($species['depth_range_min_m'] !== null || $species['depth_range_max_m'] !== null)
    ? $fmt($species['depth_range_min_m']) . '–' . $fmt($species['depth_range_max_m']) . ' m'
    : '—';
?>
<div class="stack">
  <div class="row" style="justify-content:space-between;align-items:center;">
    <div>
      <h1 class="mt-0">
        <?= e($species['common_name']) ?>
        <?= $species['is_group'] ? '<span class="badge badge-planned">Group</span>' : '' ?>
        <?= $species['account_id'] === null ? '<span class="badge badge-active">Official catalogue</span>' : '<span class="badge badge-planned">Custom (' . e(ucfirst($species['review_status'])) . ')</span>' ?>
      </h1>
      <?php if (!empty($species['scientific_name'])): ?><p class="muted" style="margin:0;"><em><?= e($species['scientific_name']) ?></em></p><?php endif; ?>
    </div>
    <div class="row">
      <span class="badge badge-<?= e($status['badge']) ?>"><?= e($status['label']) ?></span>
      <form method="post" action="<?= e(app_url('species/' . $species['id'] . '/wanted/toggle')) ?>" style="margin:0;">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-secondary"><?= $isWanted ? '★ Wanted' : '☆ Want it' ?></button>
      </form>
      <?php if ($isEditable): ?>
        <a href="<?= e(app_url('species/' . $species['id'] . '/edit')) ?>" class="btn btn-secondary">Edit</a>
        <form method="post" action="<?= e(app_url('species/' . $species['id'] . '/delete')) ?>" onsubmit="return confirm('Delete this species and its encounter history?');" style="margin:0;">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-secondary" style="color:var(--color-danger);">Delete</button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Your tracking summary</h2>
    <div class="stat-row">
      <div class="stat-tile"><div class="value"><?= (int) $species['encounter_count'] ?></div><div class="label">Encounters</div></div>
      <div class="stat-tile"><div class="value"><?= $fmt($species['first_sighting']) ?></div><div class="label">First sighting</div></div>
      <div class="stat-tile"><div class="value"><?= count($diveLocations) ?></div><div class="label">Locations</div></div>
    </div>
    <?php if (!empty($diveLocations)): ?>
      <p style="margin-top:var(--space-3);">
        <strong>Encountered at:</strong>
        <?php foreach ($diveLocations as $i => $loc): ?><?= $i > 0 ? ', ' : ' ' ?><?= module_link('dive.sites', 'dive-sites/' . $loc['dive_site_id'], (string) $loc['dive_site_name']) ?><?php endforeach; ?>
      </p>
    <?php endif; ?>
    <?php if (!empty($foundAt) && module_on('dive.sites')): ?>
      <p style="margin-top:var(--space-3);margin-bottom:0;">
        <strong>Found at:</strong>
        <?php foreach ($foundAt as $i => $site): ?><?= $i > 0 ? ', ' : ' ' ?><a href="<?= e(app_url('dive-sites/' . $site['id'] . '#marine-life')) ?>"><?= e($site['name']) ?></a><?php if ($site['likelihood']): ?> <span class="muted" style="font-size:.85em;">(<?= e(strtolower($site['likelihood'])) ?>)</span><?php endif; ?><?php endforeach; ?>
      </p>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2 class="mt-0">Details</h2>
    <div class="table-scroll">
      <table>
      <tr><th>Category</th><td><?= $fmt($species['category']) ?></td><th>Family</th><td><?= $fmt($species['family']) ?></td></tr>
      <tr><th>Habitat</th><td><?= $fmt($species['habitat']) ?></td><th>Typical depth</th><td><?= $depthRange ?></td></tr>
      <tr><th>Difficulty to ID</th><td><?= $fmt($species['difficulty']) ?></td><th>Conservation status</th><td><?= $fmt($species['conservation_status']) ?></td></tr>
    </table>
      </div>
    <?php if (!empty($species['description'])): ?><p style="margin-top:var(--space-3);"><?= e($species['description']) ?></p><?php endif; ?>
    <?php if (!empty($species['geographic_distribution'])): ?><p><strong>Distribution:</strong> <?= e($species['geographic_distribution']) ?></p><?php endif; ?>
    <?php if (!empty($species['identification_notes'])): ?><p><strong>Identification:</strong> <?= e($species['identification_notes']) ?></p><?php endif; ?>
    <?php if (!empty($species['similar_species'])): ?><p><strong>Similar species:</strong> <?= e($species['similar_species']) ?></p><?php endif; ?>
    <?php if (!empty($species['typical_encounter_info'])): ?><p><strong>Typical encounter:</strong> <?= e($species['typical_encounter_info']) ?></p><?php endif; ?>
    <?php if (!empty($aliases)): ?><p><strong>Also known as:</strong> <?= implode(', ', array_map(static fn ($a) => e($a['common_name']), $aliases)) ?></p><?php endif; ?>
  </div>

  <?php if (!empty($children)): ?>
    <div class="card">
      <h2 class="mt-0">Species in this group</h2>
      <ul>
        <?php foreach ($children as $child): ?>
          <li><a href="<?= e(app_url('species/' . $child['id'])) ?>"><?= e($child['common_name']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <div class="card">
    <h2 class="mt-0">Your personal notes</h2>
    <form method="post" action="<?= e(app_url('species/' . $species['id'] . '/notes')) ?>">
      <?= csrf_field() ?>
      <div class="form-group">
        <textarea name="notes" rows="3"><?= e($personalNotes) ?></textarea>
      </div>
      <button type="submit" class="btn btn-primary btn-sm">Save notes</button>
    </form>
  </div>

  <div class="card">
    <h2 class="mt-0">Photos &amp; videos</h2>
    <?php $redirectTo = 'species/' . $species['id']; ?>
    <?= View::render('media/_upload_form', ['redirectTo' => $redirectTo, 'entityType' => 'species', 'entityId' => $species['id']], null) ?>
    <?= View::render('media/_grid', ['items' => $media, 'redirectTo' => $redirectTo], null) ?>
  </div>

  <div class="card">
    <h2 class="mt-0">Encounter history</h2>
    <?php if (!empty($_GET['encounter_error'])): ?>
      <div class="alert alert-error"><?= e($_GET['encounter_error']) ?></div>
    <?php endif; ?>
    <?php if (empty($encounters)): ?>
      <p class="muted">No encounters logged yet.</p>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Date</th><th>Where</th><th>Notes</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($encounters as $enc): ?>
            <tr>
              <td><?= e($enc['encounter_date']) ?></td>
              <td>
                <?php if ($enc['dive_id']): ?>
                  <?= module_link('dive.logging', 'dives/' . $enc['dive_id'], 'Dive #' . ($enc['dive_number'] ?? $enc['dive_id']) . ' — ' . $enc['dive_dive_site_name']) ?>
                <?php elseif ($enc['tagged_site_name']): ?>
                  <?= e($enc['tagged_site_name']) ?> <span class="muted">(no dive logged)</span>
                <?php else: ?>
                  <span class="muted">Not linked</span>
                <?php endif; ?>
              </td>
              <td><?= $fmt($enc['notes']) ?></td>
              <td>
                <form method="post" action="<?= e(app_url('species/' . $species['id'] . '/encounters/' . $enc['id'] . '/delete')) ?>" style="margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-sm btn-secondary">Delete</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>

    <h3>Log a sighting</h3>
    <p class="help-text">For sightings during a logged dive, tag this species from that dive's edit form instead — this is for standalone sightings.</p>
    <form method="post" action="<?= e(app_url('species/' . $species['id'] . '/encounters')) ?>">
      <?= csrf_field() ?>
      <div class="row">
        <div class="form-group">
          <label for="encounter_date">Date *</label>
          <input type="date" id="encounter_date" name="encounter_date" value="<?= e(date('Y-m-d')) ?>" required>
        </div>
        <div class="form-group" style="flex:1;">
          <label for="encounter_notes">Notes</label>
          <input type="text" id="encounter_notes" name="notes">
        </div>
      </div>
      <button type="submit" class="btn btn-primary btn-sm">Log sighting</button>
    </form>
  </div>

  <a href="<?= e(app_url('species')) ?>" class="btn btn-secondary">&larr; Back to Species</a>
</div>
