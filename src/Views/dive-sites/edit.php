<?php use DivingOS\Core\Http\View; ?>
<div class="stack">
  <h1 class="mt-0">Edit site</h1>
  <?php if (!empty($error)): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
  <?php endif; ?>
  <?= View::render('dive-sites/_form', [
      'values' => $values,
      'system' => $system,
      'siteTypes' => $siteTypes,
      'waterBodyTypes' => $waterBodyTypes,
      'formAction' => app_url('dive-sites/' . $siteId),
      'submitLabel' => 'Save changes',
  ], null) ?>
</div>
