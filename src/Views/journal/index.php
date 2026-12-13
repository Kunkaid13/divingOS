<?php
$fmtDate = static fn (?string $d): string => $d ? date('j F Y', strtotime($d)) : '';
$excerpt = static function (?string $text, int $len = 170): string {
    $text = trim(preg_replace('/\s+/', ' ', strip_tags((string) $text)));

    return mb_strlen($text) > $len ? mb_substr($text, 0, $len) . '…' : $text;
};
$featured = $entries[0] ?? null;
$rest = array_slice($entries, 1);
?>
<div class="stack">
  <div class="page-head">
    <div><h1><?= icon('book') ?> Field Journal</h1><p class="page-sub">Share your dive stories</p></div>
    <div class="page-actions">
      <?php if (module_on('media.storage')): ?><a href="<?= e(app_url('media')) ?>" class="btn btn-secondary"><?= icon('camera') ?> Media</a><?php endif; ?>
      <a href="<?= e(app_url('journal/create')) ?>" class="btn btn-primary"><?= icon('plus') ?> New entry</a>
    </div>
  </div>

  <?php if (!$featured): ?>
    <div class="card"><p class="muted mb-0">No journal entries yet. <a href="<?= e(app_url('journal/create')) ?>">Write your first one</a>.</p></div>
  <?php else: ?>
    <?php $cover = $covers[(int) $featured['id']] ?? null; ?>
    <div class="layout-split layout-split-wide">
      <a class="tile tile-wide scene <?= e(scene_class('j' . $featured['id'])) ?>" href="<?= e(app_url('journal/' . $featured['id'])) ?>" style="aspect-ratio:auto;min-height:240px;">
        <?php if ($cover): ?><img src="<?= e(app_url('media/' . $cover . '/thumb')) ?>" alt=""><?php endif; ?>
        <span class="tile-badge badge badge-<?= $featured['visibility'] === 'private' ? 'muted' : 'active' ?>"><?= e(ucfirst($featured['visibility'])) ?></span>
      </a>
      <div class="card stack-sm">
        <h2 class="mb-0"><a href="<?= e(app_url('journal/' . $featured['id'])) ?>" style="color:inherit;text-decoration:none;"><?= e($featured['title']) ?></a></h2>
        <span class="muted" style="font-size:.88rem;"><?= e($fmtDate($featured['dive_date'] ?? $featured['created_at'])) ?><?= $featured['dive_site_name'] ? ' &middot; ' . e($featured['dive_site_name']) : '' ?></span>
        <?php if ($featured['rating']): ?><span style="color:var(--color-warning);"><?= str_repeat('★', (int) $featured['rating']) ?></span><?php endif; ?>
        <p class="mb-0" style="color:#d3d8ff;"><?= e($excerpt($featured['body'] ?? $featured['highlights'] ?? '', 260)) ?></p>
        <div class="row" style="margin-top:auto;align-items:center;justify-content:space-between;">
          <a href="<?= e(app_url('journal/' . $featured['id'])) ?>">Read entry &rarr;</a>
          <span class="row-actions">
            <a href="<?= e(app_url('journal/' . $featured['id'] . '/edit')) ?>" class="icon-btn" title="Edit" aria-label="Edit"><?= icon('edit') ?></a>
            <form method="post" action="<?= e(app_url('journal/' . $featured['id'] . '/delete')) ?>" onsubmit="return confirm('Delete this journal entry?');">
              <?= csrf_field() ?>
              <button type="submit" class="icon-btn danger" title="Delete" aria-label="Delete"><?= icon('trash') ?></button>
            </form>
          </span>
        </div>
      </div>
    </div>

    <?php if ($rest): ?>
      <div class="grid-cards">
        <?php foreach ($rest as $entry): ?>
          <?php $cover = $covers[(int) $entry['id']] ?? null; ?>
          <a class="tile scene <?= e(scene_class('j' . $entry['id'])) ?>" href="<?= e(app_url('journal/' . $entry['id'])) ?>">
            <?php if ($cover): ?><img src="<?= e(app_url('media/' . $cover . '/thumb')) ?>" alt="" loading="lazy"><?php else: ?><span class="tile-icon"><?= icon('book') ?></span><?php endif; ?>
            <?php if ($entry['visibility'] !== 'private'): ?><span class="tile-badge badge badge-active"><?= e(ucfirst($entry['visibility'])) ?></span><?php endif; ?>
            <span class="tile-caption">
              <strong><?= e($entry['title']) ?></strong>
              <span><?= e($fmtDate($entry['dive_date'] ?? $entry['created_at'])) ?><?= $entry['rating'] ? ' &middot; ' . str_repeat('★', (int) $entry['rating']) : '' ?></span>
            </span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>
