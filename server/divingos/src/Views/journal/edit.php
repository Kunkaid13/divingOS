<?php use DivingOS\Core\Http\View; ?>
<div class="stack">
  <h1 class="mt-0">Edit entry</h1>
  <?php if (!empty($error)): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
  <?php endif; ?>
  <?= View::render('journal/_form', [
      'values' => $values,
      'dive' => $dive,
      'visibilities' => $visibilities,
      'formAction' => app_url('journal/' . $entryId),
      'submitLabel' => 'Save changes',
  ], null) ?>
</div>
