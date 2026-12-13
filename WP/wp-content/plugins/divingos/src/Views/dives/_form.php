<?php
/**
 * Shared by create.php and edit.php. Expects: $values (flat field-name =>
 * value, matches DiveService::parseInput()'s input keys), $system,
 * $options, $formAction, $submitLabel. All numeric fields are already in
 * the diver's preferred unit (Units::*ToDisplay()) — see
 * DiveService::toFormValues().
 */
use DivingOS\Core\Support\Units;

$v = static fn (string $key) => e((string) ($values[$key] ?? ''));
$depthLabel = Units::depthLabel($system);
$tempLabel = Units::tempLabel($system);
$pressureLabel = Units::pressureLabel($system);
?>
<form method="post" action="<?= e($formAction) ?>">
  <?= csrf_field() ?>

  <div class="card">
    <h2 class="mt-0">Basic information</h2>
    <div class="row">
      <div class="form-group" style="width:120px;">
        <label for="dive_number">Dive #</label>
        <input type="text" id="dive_number" name="dive_number" value="<?= $v('dive_number') ?>">
      </div>
      <div class="form-group" style="flex:1;">
        <label for="dive_date">Date *</label>
        <input type="date" id="dive_date" name="dive_date" value="<?= $v('dive_date') ?>" required>
      </div>
      <div class="form-group">
        <label for="start_time">Start time</label>
        <input type="time" id="start_time" name="start_time" value="<?= $v('start_time') ?>">
      </div>
      <div class="form-group">
        <label for="end_time">End time</label>
        <input type="time" id="end_time" name="end_time" value="<?= $v('end_time') ?>">
      </div>
      <div class="form-group" style="width:140px;">
        <label for="duration_minutes">Duration (min)</label>
        <input type="text" id="duration_minutes" name="duration_minutes" value="<?= $v('duration_minutes') ?>">
      </div>
    </div>
    <div class="row">
      <div class="form-group" style="flex:1;">
        <label for="dive_site_id">Dive site *</label>
        <select id="dive_site_id" name="dive_site_id">
          <option value="">— New site —</option>
          <?php foreach ($options['sites'] as $site): ?>
            <option value="<?= (int) $site['id'] ?>" <?= (int) ($values['dive_site_id'] ?? 0) === (int) $site['id'] ? 'selected' : '' ?>>
              <?= e($site['name']) ?><?= $site['country'] ? ' (' . e($site['country']) . ')' : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
        <input type="text" id="dive_site_name_new" name="dive_site_name_new" placeholder="Or type a new site name" value="<?= empty($values['dive_site_id']) ? $v('dive_site_name') : '' ?>" style="margin-top:var(--space-1);">
        <div class="help-text">Pick an existing site, or type a new name to create one.</div>
      </div>
      <?php if (!empty($options['trips'])): ?>
        <div class="form-group">
          <label for="trip_id">Trip</label>
          <select id="trip_id" name="trip_id">
            <option value="">— None —</option>
            <?php foreach ($options['trips'] as $trip): ?>
              <option value="<?= (int) $trip['id'] ?>" <?= (int) ($values['trip_id'] ?? 0) === (int) $trip['id'] ? 'selected' : '' ?>><?= e($trip['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>
      <div class="form-group">
        <label for="buddy">Buddy</label>
        <input type="text" id="buddy" name="buddy" value="<?= $v('buddy') ?>">
      </div>
      <div class="form-group">
        <label for="dive_master">Dive master</label>
        <input type="text" id="dive_master" name="dive_master" value="<?= $v('dive_master') ?>">
      </div>
      <div class="form-group">
        <label for="access_type">Shore / boat</label>
        <select id="access_type" name="access_type">
          <option value="">—</option>
          <option value="shore" <?= ($values['access_type'] ?? '') === 'shore' ? 'selected' : '' ?>>Shore</option>
          <option value="boat" <?= ($values['access_type'] ?? '') === 'boat' ? 'selected' : '' ?>>Boat</option>
        </select>
      </div>
      <div class="form-group">
        <label for="entry_method">Entry method</label>
        <input type="text" id="entry_method" name="entry_method" list="entry-methods" value="<?= $v('entry_method') ?>">
        <datalist id="entry-methods">
          <?php foreach ($options['entryMethods'] as $opt): ?><option value="<?= e($opt) ?>"><?php endforeach; ?>
        </datalist>
      </div>
      <div class="form-group">
        <label for="dive_type">Dive type</label>
        <input type="text" id="dive_type" name="dive_type" list="dive-types" value="<?= $v('dive_type') ?>">
        <datalist id="dive-types">
          <?php foreach ($options['diveTypes'] as $opt): ?><option value="<?= e($opt) ?>"><?php endforeach; ?>
        </datalist>
      </div>
    </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Conditions</h2>
    <div class="row">
      <div class="form-group">
        <label for="max_depth">Max depth (<?= e($depthLabel) ?>)</label>
        <input type="text" id="max_depth" name="max_depth" value="<?= $v('max_depth') ?>">
      </div>
      <div class="form-group">
        <label for="avg_depth">Avg depth (<?= e($depthLabel) ?>)</label>
        <input type="text" id="avg_depth" name="avg_depth" value="<?= $v('avg_depth') ?>">
      </div>
      <div class="form-group">
        <label for="water_temp">Water temp (<?= e($tempLabel) ?>)</label>
        <input type="text" id="water_temp" name="water_temp" value="<?= $v('water_temp') ?>">
      </div>
      <div class="form-group">
        <label for="air_temp">Air temp (<?= e($tempLabel) ?>)</label>
        <input type="text" id="air_temp" name="air_temp" value="<?= $v('air_temp') ?>">
      </div>
      <div class="form-group">
        <label for="visibility">Visibility (<?= e($depthLabel) ?>)</label>
        <input type="text" id="visibility" name="visibility" value="<?= $v('visibility') ?>">
      </div>
    </div>
    <div class="row">
      <div class="form-group">
        <label for="current">Current</label>
        <select id="current" name="current">
          <option value="">—</option>
          <?php foreach ($options['currentOptions'] as $opt): ?>
            <option value="<?= e($opt) ?>" <?= ($values['current'] ?? '') === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="swell">Swell</label>
        <select id="swell" name="swell">
          <option value="">—</option>
          <?php foreach ($options['swellOptions'] as $opt): ?>
            <option value="<?= e($opt) ?>" <?= ($values['swell'] ?? '') === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="tide">Tide</label>
        <select id="tide" name="tide">
          <option value="">—</option>
          <?php foreach ($options['tideOptions'] as $opt): ?>
            <option value="<?= e($opt) ?>" <?= ($values['tide'] ?? '') === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group" style="flex:1;">
        <label for="surface_conditions">Surface conditions</label>
        <input type="text" id="surface_conditions" name="surface_conditions" value="<?= $v('surface_conditions') ?>">
      </div>
      <div class="form-group" style="flex:1;">
        <label for="weather">Weather</label>
        <input type="text" id="weather" name="weather" value="<?= $v('weather') ?>">
      </div>
    </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Gas &amp; cylinder</h2>
    <div class="row">
      <div class="form-group">
        <label for="gas_type">Gas type</label>
        <select id="gas_type" name="gas_type">
          <option value="">—</option>
          <?php foreach ($options['gasTypes'] as $opt): ?>
            <option value="<?= e($opt) ?>" <?= ($values['gas_type'] ?? '') === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="nitrox_percentage">Nitrox %</label>
        <input type="text" id="nitrox_percentage" name="nitrox_percentage" value="<?= $v('nitrox_percentage') ?>">
      </div>
      <div class="form-group">
        <label for="cylinder_size">Cylinder size</label>
        <input type="text" id="cylinder_size" name="cylinder_size" value="<?= $v('cylinder_size') ?>">
      </div>
      <div class="form-group">
        <label for="cylinder_unit">Cylinder unit</label>
        <select id="cylinder_unit" name="cylinder_unit">
          <option value="">—</option>
          <option value="liters" <?= ($values['cylinder_unit'] ?? '') === 'liters' ? 'selected' : '' ?>>Litres</option>
          <option value="cuft" <?= ($values['cylinder_unit'] ?? '') === 'cuft' ? 'selected' : '' ?>>Cu ft</option>
        </select>
        <div class="help-text">SAC/RMV is only calculated for litre-rated cylinders.</div>
      </div>
      <div class="form-group">
        <label for="start_pressure">Start pressure (<?= e($pressureLabel) ?>)</label>
        <input type="text" id="start_pressure" name="start_pressure" value="<?= $v('start_pressure') ?>">
      </div>
      <div class="form-group">
        <label for="end_pressure">End pressure (<?= e($pressureLabel) ?>)</label>
        <input type="text" id="end_pressure" name="end_pressure" value="<?= $v('end_pressure') ?>">
      </div>
      <div class="form-group">
        <label for="ppo2">PPO2</label>
        <input type="text" id="ppo2" name="ppo2" value="<?= $v('ppo2') ?>">
      </div>
    </div>
  </div>

  <?php if (!empty($options['equipment']) && !module_on('equipment.inventory')): ?>
    <?php foreach ($selectedEquipmentIds as $id): ?><input type="hidden" name="equipment_ids[]" value="<?= (int) $id ?>"><?php endforeach; ?>
  <?php elseif (!empty($options['equipment'])): ?>
    <div class="card">
      <h2 class="mt-0">Equipment used</h2>
      <div class="row">
        <?php foreach ($options['equipment'] as $eq): ?>
          <label style="display:flex;align-items:center;gap:4px;font-weight:400;">
            <input type="checkbox" name="equipment_ids[]" value="<?= (int) $eq['id'] ?>" <?= in_array((int) $eq['id'], $selectedEquipmentIds, true) ? 'checked' : '' ?>>
            <?= e(trim(($eq['manufacturer'] ?? '') . ' ' . ($eq['model'] ?? '') . ' — ' . $eq['equipment_type'])) ?>
          </label>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

  <?php if (!empty($options['species']) && !module_on('species.tracking')): ?>
    <?php foreach ($selectedSpeciesIds as $id): ?><input type="hidden" name="species_ids[]" value="<?= (int) $id ?>"><?php endforeach; ?>
  <?php elseif (!empty($options['species'])): ?>
    <div class="card">
      <h2 class="mt-0">Species seen</h2>
      <div class="row">
        <?php foreach ($options['species'] as $sp): ?>
          <label style="display:flex;align-items:center;gap:4px;font-weight:400;">
            <input type="checkbox" name="species_ids[]" value="<?= (int) $sp['id'] ?>" <?= in_array((int) $sp['id'], $selectedSpeciesIds, true) ? 'checked' : '' ?>>
            <?= e($sp['common_name']) ?>
          </label>
        <?php endforeach; ?>
      </div>
      <div class="help-text">Only species already in your <a href="<?= e(app_url('species')) ?>">Species tracker</a> show up here — add a new one there first.</div>
    </div>
  <?php endif; ?>

  <div class="card">
    <h2 class="mt-0">Notes</h2>
    <div class="form-group">
      <textarea id="notes" name="notes" rows="4"><?= $v('notes') ?></textarea>
    </div>
  </div>

  <button type="submit" class="btn btn-primary"><?= e($submitLabel) ?></button>
  <a href="<?= e(app_url('dives')) ?>" class="btn btn-secondary">Cancel</a>
</form>
