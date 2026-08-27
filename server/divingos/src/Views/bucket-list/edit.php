<?php
$v = static fn (string $key) => e((string) ($values[$key] ?? ''));
?>
<div class="stack">
  <h1 class="mt-0">Edit bucket list item</h1>
  <?php if (!empty($error)): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
  <?php endif; ?>

  <div class="card">
    <form method="post" action="<?= e(app_url('bucket-list/' . $itemId)) ?>">
      <?= csrf_field() ?>
      <div class="row">
        <div class="form-group" style="flex:1;">
          <label for="title">Title *</label>
          <input type="text" id="title" name="title" value="<?= $v('title') ?>" required>
        </div>
        <div class="form-group">
          <label for="category">Category</label>
          <select id="category" name="category">
            <?php foreach ($categories as $c): ?>
              <option value="<?= e($c) ?>" <?= ($values['category'] ?? '') === $c ? 'selected' : '' ?>><?= e($c) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="priority">Priority</label>
          <select id="priority" name="priority">
            <?php foreach ($priorities as $p): ?>
              <option value="<?= e($p) ?>" <?= ($values['priority'] ?? '') === $p ? 'selected' : '' ?>><?= e($p) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="linked_dive_site_id">Existing dive site (optional)</label>
          <select id="linked_dive_site_id" name="linked_dive_site_id">
            <option value="">— None —</option>
            <?php foreach ($diveSites as $s): ?>
              <option value="<?= (int) $s['id'] ?>" <?= (string) ($values['linked_dive_site_id'] ?? '') === (string) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="location_text">Or a place not in your sites yet</label>
          <input type="text" id="location_text" name="location_text" value="<?= $v('location_text') ?>">
        </div>
        <div class="form-group">
          <label for="target_date">Target date</label>
          <input type="date" id="target_date" name="target_date" value="<?= $v('target_date') ?>">
        </div>
      </div>
      <div class="form-group">
        <label for="notes">Notes</label>
        <textarea id="notes" name="notes" rows="3"><?= $v('notes') ?></textarea>
      </div>
      <button type="submit" class="btn btn-primary">Save changes</button>
      <a href="<?= e(app_url('bucket-list')) ?>" class="btn btn-secondary">Cancel</a>
    </form>
  </div>
</div>
