<?php
/** Shared by create.php and edit.php. Expects: $values, $statuses, $formAction, $submitLabel. */
$v = static fn (string $key) => e((string) ($values[$key] ?? ''));
?>
<form method="post" action="<?= e($formAction) ?>">
  <?= csrf_field() ?>

  <div class="card">
    <h2 class="mt-0">Trip details</h2>
    <div class="row">
      <div class="form-group" style="flex:1;">
        <label for="name">Trip name *</label>
        <input type="text" id="name" name="name" value="<?= $v('name') ?>" required>
      </div>
      <div class="form-group">
        <label for="destination">Destination</label>
        <input type="text" id="destination" name="destination" value="<?= $v('destination') ?>">
      </div>
      <div class="form-group">
        <label for="status">Status</label>
        <select id="status" name="status">
          <?php foreach ($statuses as $opt): ?>
            <option value="<?= e($opt) ?>" <?= ($values['status'] ?? 'Planning') === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="row">
      <div class="form-group">
        <label for="start_date">Start date</label>
        <input type="date" id="start_date" name="start_date" value="<?= $v('start_date') ?>">
      </div>
      <div class="form-group">
        <label for="end_date">End date</label>
        <input type="date" id="end_date" name="end_date" value="<?= $v('end_date') ?>">
      </div>
      <div class="form-group">
        <label for="dive_operator">Dive operator</label>
        <input type="text" id="dive_operator" name="dive_operator" value="<?= $v('dive_operator') ?>">
      </div>
    </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Logistics</h2>
    <div class="form-group">
      <label for="accommodation">Accommodation</label>
      <textarea id="accommodation" name="accommodation" rows="2"><?= $v('accommodation') ?></textarea>
    </div>
    <div class="form-group">
      <label for="transport">Transport</label>
      <textarea id="transport" name="transport" rows="2"><?= $v('transport') ?></textarea>
    </div>
    <div class="form-group">
      <label for="bookings">Bookings</label>
      <textarea id="bookings" name="bookings" rows="2" placeholder="Confirmation numbers, references..."><?= $v('bookings') ?></textarea>
    </div>
    <div class="form-group">
      <label for="contacts">Contacts</label>
      <textarea id="contacts" name="contacts" rows="2"><?= $v('contacts') ?></textarea>
    </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Notes</h2>
    <div class="form-group">
      <textarea id="notes" name="notes" rows="3" placeholder="General notes — also doubles as your key memories once the trip is done"><?= $v('notes') ?></textarea>
    </div>
  </div>

  <button type="submit" class="btn btn-primary"><?= e($submitLabel) ?></button>
  <a href="<?= e(app_url('trips')) ?>" class="btn btn-secondary">Cancel</a>
</form>
