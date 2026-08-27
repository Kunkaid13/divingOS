<?php
/**
 * Shared by create.php and edit.php. Expects: $values, $system, $siteTypes,
 * $formAction, $submitLabel.
 */
use DivingOS\Core\Support\Units;

$v = static fn (string $key) => e((string) ($values[$key] ?? ''));
$depthLabel = Units::depthLabel($system);
?>
<form method="post" action="<?= e($formAction) ?>">
  <?= csrf_field() ?>

  <div class="card">
    <h2 class="mt-0">Site details</h2>
    <div class="row">
      <div class="form-group" style="flex:1;">
        <label for="name">Name *</label>
        <input type="text" id="name" name="name" value="<?= $v('name') ?>" required>
      </div>
      <div class="form-group">
        <label for="site_type">Type</label>
        <input type="text" id="site_type" name="site_type" list="site-types" value="<?= $v('site_type') ?>">
        <datalist id="site-types">
          <?php foreach ($siteTypes as $opt): ?><option value="<?= e($opt) ?>"><?php endforeach; ?>
        </datalist>
      </div>
      <div class="form-group">
        <label for="typical_depth">Typical depth (<?= e($depthLabel) ?>)</label>
        <input type="text" id="typical_depth" name="typical_depth" value="<?= $v('typical_depth') ?>">
      </div>
      <div class="form-group">
        <label for="water_body_type">Ocean or landlocked</label>
        <select id="water_body_type" name="water_body_type">
          <option value="">—</option>
          <?php foreach ($waterBodyTypes as $opt): ?>
            <option value="<?= e($opt) ?>" <?= ($values['water_body_type'] ?? '') === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="row">
      <div class="form-group">
        <label for="latitude">Latitude</label>
        <input type="text" id="latitude" name="latitude" value="<?= $v('latitude') ?>" placeholder="e.g. -34.1234">
      </div>
      <div class="form-group">
        <label for="longitude">Longitude</label>
        <input type="text" id="longitude" name="longitude" value="<?= $v('longitude') ?>" placeholder="e.g. 18.4567">
      </div>
      <div class="form-group">
        <label for="country">Country</label>
        <input type="text" id="country" name="country" value="<?= $v('country') ?>">
      </div>
      <div class="form-group">
        <label for="region">Region</label>
        <input type="text" id="region" name="region" value="<?= $v('region') ?>">
      </div>
    </div>
    <div class="form-group">
      <label for="description">Description</label>
      <textarea id="description" name="description" rows="3"><?= $v('description') ?></textarea>
    </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Access &amp; conditions</h2>
    <div class="form-group">
      <label for="access_info">Access information</label>
      <textarea id="access_info" name="access_info" rows="2"><?= $v('access_info') ?></textarea>
    </div>
    <div class="form-group">
      <label for="hazards">Hazards</label>
      <textarea id="hazards" name="hazards" rows="2"><?= $v('hazards') ?></textarea>
    </div>
    <div class="form-group">
      <label for="conditions_notes">Typical conditions</label>
      <textarea id="conditions_notes" name="conditions_notes" rows="2"><?= $v('conditions_notes') ?></textarea>
    </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Your notes</h2>
    <div class="form-group">
      <textarea id="notes" name="notes" rows="3"><?= $v('notes') ?></textarea>
    </div>
  </div>

  <button type="submit" class="btn btn-primary"><?= e($submitLabel) ?></button>
  <a href="<?= e(app_url('dive-sites')) ?>" class="btn btn-secondary">Cancel</a>
</form>
