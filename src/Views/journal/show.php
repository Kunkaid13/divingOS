<?php use DivingOS\Core\Http\View; ?>
<div class="stack">
  <div class="row" style="justify-content:space-between;align-items:center;">
    <h1 class="mt-0"><?= e($entry['title']) ?></h1>
    <div class="row">
      <a href="<?= e(app_url('journal/' . $entry['id'] . '/edit')) ?>" class="btn btn-secondary">Edit</a>
      <form method="post" action="<?= e(app_url('journal/' . $entry['id'] . '/delete')) ?>" onsubmit="return confirm('Delete this journal entry?');" style="margin:0;">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-secondary" style="color:var(--color-danger);">Delete</button>
      </form>
    </div>
  </div>

  <div class="card">
    <span class="badge badge-<?= $entry['visibility'] === 'private' ? 'planned' : 'active' ?>"><?= e(ucfirst($entry['visibility'])) ?></span>
    <?php if ($entry['visibility'] !== 'private'): ?>
      <span class="muted">Share link: <a href="<?= e($shareUrl) ?>" target="_blank" rel="noopener"><?= e($shareUrl) ?></a></span>
    <?php else: ?>
      <span class="help-text">Set visibility to Shared or Public (via Edit) to get a link others can open without logging in.</span>
    <?php endif; ?>
  </div>

  <?= View::render('journal/_entry', ['entry' => $entry, 'species' => $species], null) ?>

  <div class="card">
    <h2 class="mt-0">Photos &amp; videos</h2>
    <?php $redirectTo = 'journal/' . $entry['id']; ?>
    <?= View::render('media/_upload_form', ['redirectTo' => $redirectTo, 'entityType' => 'journal_entry', 'entityId' => $entry['id']], null) ?>
    <?= View::render('media/_grid', ['items' => $media, 'redirectTo' => $redirectTo], null) ?>
  </div>

  <a href="<?= e(app_url('journal')) ?>" class="btn btn-secondary">&larr; Back to Journal</a>
</div>
