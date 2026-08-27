<?php use DivingOS\Core\Http\View; ?>
<div class="stack">
  <h1 class="mt-0">Plan a trip</h1>
  <?php if (!empty($error)): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
  <?php endif; ?>
  <?= View::render('trips/_form', [
      'values' => $values,
      'statuses' => $statuses,
      'formAction' => app_url('trips'),
      'submitLabel' => 'Save trip',
  ], null) ?>
</div>
