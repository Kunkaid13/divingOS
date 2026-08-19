<?php use DivingOS\Core\Http\View; ?>
<div class="stack">
  <h1 class="mt-0">Edit trip</h1>
  <?php if (!empty($error)): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
  <?php endif; ?>
  <?= View::render('trips/_form', [
      'values' => $values,
      'statuses' => $statuses,
      'formAction' => app_url('trips/' . $tripId),
      'submitLabel' => 'Save changes',
  ], null) ?>
</div>
