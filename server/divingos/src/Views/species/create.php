<?php use DivingOS\Core\Http\View; ?>
<div class="stack">
  <h1 class="mt-0">Add a custom species</h1>
  <p class="muted">Your own entries stay private to your account unless an admin later promotes them into the shared catalogue.</p>
  <?php if (!empty($error)): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
  <?php endif; ?>
  <?= View::render('species/_form', [
      'values' => $values,
      'categories' => $categories,
      'difficulties' => $difficulties,
      'conservationStatuses' => $conservationStatuses,
      'groupOptions' => $groupOptions,
      'formAction' => app_url('species'),
      'submitLabel' => 'Save species',
  ], null) ?>
</div>
