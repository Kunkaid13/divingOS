<?php use DivingOS\Core\Http\View; ?>
<div class="stack">
  <h1 class="mt-0">Edit species</h1>
  <?php if (!empty($error)): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
  <?php endif; ?>
  <?= View::render('species/_form', [
      'values' => $values,
      'categories' => $categories,
      'difficulties' => $difficulties,
      'conservationStatuses' => $conservationStatuses,
      'groupOptions' => $groupOptions,
      'formAction' => app_url('species/' . $speciesId),
      'submitLabel' => 'Save changes',
  ], null) ?>
</div>
