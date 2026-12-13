<?php use DivingOS\Core\Http\View; ?>
<div class="stack">
  <h1 class="mt-0">Edit equipment</h1>
  <?php if (!empty($error)): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
  <?php endif; ?>
  <?= View::render('equipment/_form', [
      'values' => $values,
      'equipmentTypes' => $equipmentTypes,
      'statuses' => $statuses,
      'formAction' => app_url('equipment/' . $itemId),
      'submitLabel' => 'Save changes',
  ], null) ?>
</div>
