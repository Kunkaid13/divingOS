<?php
/** Shared by create.php and edit.php. Expects: $values, $dive (nullable, prefill context), $visibilities, $formAction, $submitLabel. */
$v = static fn (string $key) => e((string) ($values[$key] ?? ''));
?>
<form method="post" action="<?= e($formAction) ?>">
  <?= csrf_field() ?>
  <?php if ($dive): ?>
    <input type="hidden" name="dive_id" value="<?= (int) $dive['id'] ?>">
    <p class="muted">About dive #<?= e((string) ($dive['dive_number'] ?? $dive['id'])) ?> — <?= e($dive['dive_site_name']) ?></p>
  <?php elseif (!empty($values['dive_id'])): ?>
    <input type="hidden" name="dive_id" value="<?= (int) $values['dive_id'] ?>">
  <?php endif; ?>

  <div class="card">
    <div class="row">
      <div class="form-group" style="flex:1;">
        <label for="title">Title *</label>
        <input type="text" id="title" name="title" value="<?= $v('title') ?>" required>
      </div>
      <div class="form-group">
        <label for="rating">Rating</label>
        <select id="rating" name="rating">
          <option value="">—</option>
          <?php for ($i = 1; $i <= 5; $i++): ?>
            <option value="<?= $i ?>" <?= (string) ($values['rating'] ?? '') === (string) $i ? 'selected' : '' ?>><?= str_repeat('★', $i) ?></option>
          <?php endfor; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="visibility">Visibility</label>
        <select id="visibility" name="visibility">
          <?php foreach ($visibilities as $opt): ?>
            <option value="<?= e($opt) ?>" <?= ($values['visibility'] ?? 'private') === $opt ? 'selected' : '' ?>><?= e(ucfirst($opt)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="form-group">
      <label for="body">Entry (Markdown supported — **bold**, *italic*, # headings, [links](url))</label>
      <textarea id="body" name="body" rows="10"><?= $v('body') ?></textarea>
    </div>
  </div>

  <div class="card">
    <div class="form-group">
      <label for="highlights">Highlights</label>
      <textarea id="highlights" name="highlights" rows="2"><?= $v('highlights') ?></textarea>
    </div>
    <div class="form-group">
      <label for="lessons_learned">Lessons learned</label>
      <textarea id="lessons_learned" name="lessons_learned" rows="2"><?= $v('lessons_learned') ?></textarea>
    </div>
  </div>

  <button type="submit" class="btn btn-primary"><?= e($submitLabel) ?></button>
  <a href="<?= e(app_url('journal')) ?>" class="btn btn-secondary">Cancel</a>
</form>
