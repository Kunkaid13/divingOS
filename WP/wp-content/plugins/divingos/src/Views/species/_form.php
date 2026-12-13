<?php
/** Shared by create.php and edit.php. Expects: $values, $categories, $difficulties, $conservationStatuses, $groupOptions, $formAction, $submitLabel. */
$v = static fn (string $key) => e((string) ($values[$key] ?? ''));
?>
<form method="post" action="<?= e($formAction) ?>">
  <?= csrf_field() ?>

  <div class="card">
    <h2 class="mt-0">Species details</h2>
    <div class="row">
      <div class="form-group">
        <label for="common_name">Common name *</label>
        <input type="text" id="common_name" name="common_name" value="<?= $v('common_name') ?>" required>
      </div>
      <div class="form-group">
        <label for="scientific_name">Scientific name</label>
        <input type="text" id="scientific_name" name="scientific_name" value="<?= $v('scientific_name') ?>">
      </div>
      <div class="form-group">
        <label for="category">Category</label>
        <select id="category" name="category">
          <option value="">—</option>
          <?php foreach ($categories as $opt): ?>
            <option value="<?= e($opt) ?>" <?= ($values['category'] ?? '') === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="family">Family</label>
        <input type="text" id="family" name="family" value="<?= $v('family') ?>">
      </div>
      <div class="form-group">
        <label for="difficulty">Identification difficulty</label>
        <select id="difficulty" name="difficulty">
          <option value="">—</option>
          <?php foreach ($difficulties as $opt): ?>
            <option value="<?= e($opt) ?>" <?= ($values['difficulty'] ?? '') === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="row">
      <div class="form-group">
        <label><input type="checkbox" name="is_group" value="1" <?= !empty($values['is_group']) ? 'checked' : '' ?>> This is a group/family entry (not a single species)</label>
      </div>
      <div class="form-group" style="flex:1;">
        <label for="parent_species_id">Part of a group</label>
        <select id="parent_species_id" name="parent_species_id">
          <option value="">— None —</option>
          <?php foreach ($groupOptions as $g): ?>
            <?php if ((int) ($values['id'] ?? 0) !== (int) $g['id']): ?>
              <option value="<?= (int) $g['id'] ?>" <?= (int) ($values['parent_species_id'] ?? 0) === (int) $g['id'] ? 'selected' : '' ?>><?= e($g['common_name']) ?></option>
            <?php endif; ?>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="form-group">
      <label for="description">Description</label>
      <textarea id="description" name="description" rows="3"><?= $v('description') ?></textarea>
    </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Habitat &amp; identification</h2>
    <div class="row">
      <div class="form-group">
        <label for="habitat">Typical habitat</label>
        <input type="text" id="habitat" name="habitat" value="<?= $v('habitat') ?>">
      </div>
      <div class="form-group">
        <label for="depth_range_min_m">Typical depth min (m)</label>
        <input type="text" id="depth_range_min_m" name="depth_range_min_m" value="<?= $v('depth_range_min_m') ?>">
      </div>
      <div class="form-group">
        <label for="depth_range_max_m">Typical depth max (m)</label>
        <input type="text" id="depth_range_max_m" name="depth_range_max_m" value="<?= $v('depth_range_max_m') ?>">
      </div>
      <div class="form-group">
        <label for="conservation_status">Conservation status</label>
        <input type="text" id="conservation_status" name="conservation_status" list="conservation-statuses" value="<?= $v('conservation_status') ?>">
        <datalist id="conservation-statuses">
          <?php foreach ($conservationStatuses as $opt): ?><option value="<?= e($opt) ?>"><?php endforeach; ?>
        </datalist>
      </div>
    </div>
    <div class="form-group">
      <label for="geographic_distribution">Geographic distribution</label>
      <textarea id="geographic_distribution" name="geographic_distribution" rows="2"><?= $v('geographic_distribution') ?></textarea>
    </div>
    <div class="form-group">
      <label for="identification_notes">Identification notes</label>
      <textarea id="identification_notes" name="identification_notes" rows="2"><?= $v('identification_notes') ?></textarea>
    </div>
    <div class="form-group">
      <label for="similar_species">Similar species</label>
      <textarea id="similar_species" name="similar_species" rows="2"><?= $v('similar_species') ?></textarea>
    </div>
    <div class="form-group">
      <label for="typical_encounter_info">Typical diver encounter information</label>
      <textarea id="typical_encounter_info" name="typical_encounter_info" rows="2"><?= $v('typical_encounter_info') ?></textarea>
    </div>
  </div>

  <button type="submit" class="btn btn-primary"><?= e($submitLabel) ?></button>
  <a href="<?= e(app_url('species')) ?>" class="btn btn-secondary">Cancel</a>
</form>
