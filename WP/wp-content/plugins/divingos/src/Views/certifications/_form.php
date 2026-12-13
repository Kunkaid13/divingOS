<?php
/** Shared by create.php and edit.php. Expects: $values, $agencies, $previousOptions, $formAction, $submitLabel. */
$v = static fn (string $key) => e((string) ($values[$key] ?? ''));
?>
<form method="post" action="<?= e($formAction) ?>">
  <?= csrf_field() ?>

  <div class="card">
    <h2 class="mt-0">Certification details</h2>
    <div class="row">
      <div class="form-group">
        <label for="agency">Agency</label>
        <input type="text" id="agency" name="agency" list="cert-agencies" value="<?= $v('agency') ?>">
        <datalist id="cert-agencies">
          <?php foreach ($agencies as $opt): ?><option value="<?= e($opt) ?>"><?php endforeach; ?>
        </datalist>
      </div>
      <div class="form-group">
        <label for="name">Certification *</label>
        <input type="text" id="name" name="name" value="<?= $v('name') ?>" placeholder="e.g. Open Water Diver" required>
      </div>
      <div class="form-group">
        <label for="certification_number">Certification number</label>
        <input type="text" id="certification_number" name="certification_number" value="<?= $v('certification_number') ?>">
      </div>
      <div class="form-group">
        <label for="instructor_name">Instructor</label>
        <input type="text" id="instructor_name" name="instructor_name" value="<?= $v('instructor_name') ?>">
      </div>
      <div class="form-group">
        <label for="issue_date">Issue date</label>
        <input type="date" id="issue_date" name="issue_date" value="<?= $v('issue_date') ?>">
      </div>
      <div class="form-group">
        <label for="expiry_date">Expiry date</label>
        <input type="date" id="expiry_date" name="expiry_date" value="<?= $v('expiry_date') ?>">
      </div>
      <div class="form-group">
        <label for="previous_certification_id">Builds on</label>
        <select id="previous_certification_id" name="previous_certification_id">
          <option value="">— None —</option>
          <?php foreach ($previousOptions as $opt): ?>
            <option value="<?= (int) $opt['id'] ?>" <?= (string) ($values['previous_certification_id'] ?? '') === (string) $opt['id'] ? 'selected' : '' ?>>
              <?= e(trim(($opt['agency'] ?? '') . ' ' . $opt['name'])) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Prerequisites &amp; skills</h2>
    <div class="form-group">
      <label for="prerequisites">Prerequisites</label>
      <textarea id="prerequisites" name="prerequisites" rows="2"><?= $v('prerequisites') ?></textarea>
    </div>
    <div class="form-group">
      <label for="skills">Skills covered</label>
      <textarea id="skills" name="skills" rows="2"><?= $v('skills') ?></textarea>
    </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Notes</h2>
    <div class="form-group">
      <textarea id="notes" name="notes" rows="3"><?= $v('notes') ?></textarea>
    </div>
  </div>

  <button type="submit" class="btn btn-primary"><?= e($submitLabel) ?></button>
  <a href="<?= e(app_url('certifications')) ?>" class="btn btn-secondary">Cancel</a>
</form>
