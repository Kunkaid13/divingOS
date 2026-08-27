<?php
/** Shared by create.php and edit.php. Expects: $values, $equipmentTypes, $statuses, $formAction, $submitLabel. */
$v = static fn (string $key) => e((string) ($values[$key] ?? ''));
?>
<form method="post" action="<?= e($formAction) ?>">
  <?= csrf_field() ?>

  <div class="card">
    <h2 class="mt-0">Equipment details</h2>
    <div class="row">
      <div class="form-group">
        <label for="equipment_type">Type *</label>
        <input type="text" id="equipment_type" name="equipment_type" list="equipment-types" value="<?= $v('equipment_type') ?>" required>
        <datalist id="equipment-types">
          <?php foreach ($equipmentTypes as $opt): ?><option value="<?= e($opt) ?>"><?php endforeach; ?>
        </datalist>
      </div>
      <div class="form-group">
        <label for="manufacturer">Manufacturer</label>
        <input type="text" id="manufacturer" name="manufacturer" value="<?= $v('manufacturer') ?>">
      </div>
      <div class="form-group">
        <label for="model">Model</label>
        <input type="text" id="model" name="model" value="<?= $v('model') ?>">
      </div>
      <div class="form-group">
        <label for="serial_number">Serial number</label>
        <input type="text" id="serial_number" name="serial_number" value="<?= $v('serial_number') ?>">
      </div>
      <div class="form-group">
        <label for="status">Status</label>
        <select id="status" name="status">
          <?php foreach ($statuses as $opt): ?>
            <option value="<?= e($opt) ?>" <?= ($values['status'] ?? 'Active') === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Purchase &amp; warranty</h2>
    <div class="row">
      <div class="form-group">
        <label for="purchase_date">Purchase date</label>
        <input type="date" id="purchase_date" name="purchase_date" value="<?= $v('purchase_date') ?>">
      </div>
      <div class="form-group">
        <label for="purchase_price">Purchase price</label>
        <input type="text" id="purchase_price" name="purchase_price" value="<?= $v('purchase_price') ?>">
      </div>
      <div class="form-group">
        <label for="warranty_expires">Warranty expires</label>
        <input type="date" id="warranty_expires" name="warranty_expires" value="<?= $v('warranty_expires') ?>">
      </div>
      <div class="form-group">
        <label for="supplier">Supplier</label>
        <input type="text" id="supplier" name="supplier" value="<?= $v('supplier') ?>">
      </div>
    </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Notes</h2>
    <div class="form-group">
      <textarea id="notes" name="notes" rows="3"><?= $v('notes') ?></textarea>
    </div>
  </div>

  <button type="submit" class="btn btn-primary"><?= e($submitLabel) ?></button>
  <a href="<?= e(app_url('equipment')) ?>" class="btn btn-secondary">Cancel</a>
</form>
