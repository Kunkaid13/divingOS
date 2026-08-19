<?php use DivingOS\Core\Http\View; ?>
<div class="stack">
  <h1 class="mt-0">Edit certification</h1>
  <?php if (!empty($error)): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
  <?php endif; ?>
  <?= View::render('certifications/_form', [
      'values' => $values,
      'agencies' => $agencies,
      'previousOptions' => $previousOptions,
      'formAction' => app_url('certifications/' . $itemId),
      'submitLabel' => 'Save changes',
  ], null) ?>
</div>
