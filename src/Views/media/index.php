<?php use DivingOS\Core\Http\View; ?>
<div class="stack">
  <div class="page-head">
    <div><h1><?= icon('camera') ?> Media Library</h1><p class="page-sub">Your photos, videos and documents</p></div>
    <span class="muted"><?= number_format($usedBytes / 1048576, 1) ?> MB used</span>
  </div>

  <div class="card">
    <?= View::render('media/_upload_form', ['redirectTo' => 'media'], null) ?>
    <?= View::render('media/_grid', ['items' => $items, 'redirectTo' => 'media'], null) ?>
  </div>
</div>
