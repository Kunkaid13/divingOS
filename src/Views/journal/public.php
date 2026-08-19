<?php use DivingOS\Core\Http\View; ?>
<div class="stack">
  <div class="alert alert-success">You're viewing a <?= e($entry['visibility']) ?> journal entry — no account needed.</div>
  <h1 class="mt-0"><?= e($entry['title']) ?></h1>

  <?= View::render('journal/_entry', ['entry' => $entry], null) ?>
</div>
