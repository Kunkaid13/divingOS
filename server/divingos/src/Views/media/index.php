<?php use DivingOS\Core\Http\View; ?>
<div class="stack">
  <div class="row" style="justify-content:space-between;align-items:center;">
    <h1 class="mt-0">Media Library</h1>
    <span class="muted"><?= number_format($usedBytes / 1048576, 1) ?> MB used</span>
  </div>

  <div class="card">
    <?= View::render('media/_upload_form', ['redirectTo' => 'media'], null) ?>
    <?= View::render('media/_grid', ['items' => $items, 'redirectTo' => 'media'], null) ?>
  </div>
</div>
