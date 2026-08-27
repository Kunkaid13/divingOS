<?php
/** Shared grid. Expects: $items (media rows), $redirectTo (for delete's return path). */
$icons = ['video' => '🎬', 'document' => '📄'];
?>
<?php if (empty($items)): ?>
  <p class="muted">No media yet.</p>
<?php else: ?>
  <div class="grid-cards">
    <?php foreach ($items as $item): ?>
      <?php
      $meta = $item['meta'] ? json_decode($item['meta'], true) : [];
      $category = $meta['category'] ?? 'document';
      $fileUrl = app_url('media/' . $item['id'] . '/file');
      ?>
      <div class="card" style="padding: var(--space-2);">
        <a href="<?= e($fileUrl) ?>" target="_blank" rel="noopener" style="display:block;">
          <?php if ($category === 'image'): ?>
            <img src="<?= e(app_url('media/' . $item['id'] . '/thumb')) ?>" alt="<?= e($item['original_filename']) ?>" style="width:100%;height:140px;object-fit:cover;border-radius:var(--radius-sm);">
          <?php else: ?>
            <div style="width:100%;height:140px;display:flex;align-items:center;justify-content:center;font-size:2.5rem;background:var(--color-bg);border-radius:var(--radius-sm);">
              <?= $icons[$category] ?? '📄' ?>
            </div>
          <?php endif; ?>
        </a>
        <div class="muted" style="font-size:0.8rem;margin-top:var(--space-1);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="<?= e($item['original_filename']) ?>">
          <?= e($item['original_filename']) ?>
        </div>
        <form method="post" action="<?= e(app_url('media/' . $item['id'] . '/delete')) ?>" onsubmit="return confirm('Delete this file?');" style="margin:0;">
          <?= csrf_field() ?>
          <input type="hidden" name="redirect_to" value="<?= e($redirectTo) ?>">
          <button type="submit" class="btn btn-sm btn-secondary" style="color:var(--color-danger);width:100%;margin-top:var(--space-1);">Delete</button>
        </form>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
