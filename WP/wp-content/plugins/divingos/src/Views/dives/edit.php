<?php use DivingOS\Core\Http\View; ?>
<div class="stack">
  <h1 class="mt-0">Edit dive</h1>
  <?php if (!empty($error)): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
  <?php endif; ?>
  <?= View::render('dives/_form', [
      'values' => $values,
      'system' => $system,
      'options' => $options,
      'selectedEquipmentIds' => $selectedEquipmentIds,
      'selectedSpeciesIds' => $selectedSpeciesIds,
      'formAction' => app_url('dives/' . $diveId),
      'submitLabel' => 'Save changes',
  ], null) ?>
</div>
