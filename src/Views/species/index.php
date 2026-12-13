<?php
$categoryIcons = ['Fish' => 'fish', 'Shark' => 'fish', 'Ray' => 'wave', 'Turtle' => 'compass', 'Mammal' => 'wave', 'Cephalopod' => 'star', 'Crustacean' => 'star', 'Mollusc' => 'star', 'Coral' => 'star', 'Flora' => 'wave', 'Other' => 'fish'];
$query = static function (array $changes) use ($filters): string {
    $params = array_filter(array_merge($filters, $changes), static fn ($v) => $v !== null && $v !== '');

    return app_url('species') . ($params ? '?' . http_build_query($params) : '');
};
$total = array_sum($categoryCounts);
?>
<div class="stack">
  <div class="page-head">
    <div><h1><?= icon('fish') ?> Marine Life</h1><p class="page-sub">Explore the underwater world</p></div>
    <div class="page-actions">
      <a href="<?= e(app_url('species/goals')) ?>" class="btn btn-secondary"><?= icon('target') ?> Goals</a>
      <a href="<?= e(app_url('species/stats')) ?>" class="btn btn-secondary"><?= icon('chart') ?> Stats</a>
      <a href="<?= e(app_url('species/import')) ?>" class="btn btn-secondary"><?= icon('upload') ?> Import</a>
      <a href="<?= e(app_url('species/create')) ?>" class="btn btn-primary"><?= icon('plus') ?> Add custom species</a>
    </div>
  </div>

  <?php if (!empty($_GET['imported'])): ?>
    <div class="alert alert-success">Import complete: <?= (int) ($_GET['created'] ?? 0) ?> added, <?= (int) ($_GET['updated'] ?? 0) ?> updated, <?= (int) ($_GET['skipped'] ?? 0) ?> skipped<?= (int) ($_GET['linked'] ?? 0) > 0 ? ', ' . (int) $_GET['linked'] . ' linked to dive sites' : '' ?>.</div>
  <?php endif; ?>

  <div class="stat-row">
    <div class="stat-tile"><?= icon('fish') ?><div><div class="value"><?= (int) $statusCounts['Seen'] + (int) $statusCounts['Frequently Seen'] ?></div><div class="label">Seen</div></div></div>
    <div class="stat-tile"><?= icon('star') ?><div><div class="value"><?= (int) $statusCounts['Frequently Seen'] ?></div><div class="label">Frequently seen</div></div></div>
    <div class="stat-tile"><?= icon('target') ?><div><div class="value"><?= (int) $statusCounts['Wanted'] ?></div><div class="label">Wanted</div></div></div>
    <div class="stat-tile"><?= icon('search') ?><div><div class="value"><?= (int) $statusCounts['Not Seen'] ?></div><div class="label">Not seen yet</div></div></div>
  </div>

  <div class="layout-sidebar">
    <aside class="card stack-sm">
      <form method="get" action="<?= e(app_url('species')) ?>" class="stack-sm">
        <?php if (!empty($filters['category'])): ?><input type="hidden" name="category" value="<?= e($filters['category']) ?>"><?php endif; ?>
        <label for="search" class="mb-0">Search species</label>
        <input type="search" id="search" name="search" placeholder="Name or scientific name…" value="<?= e($filters['search'] ?? '') ?>">
        <label for="difficulty" class="mb-0">Difficulty to spot</label>
        <select id="difficulty" name="difficulty">
          <option value="">Any</option>
          <?php foreach ($difficulties as $opt): ?>
            <option value="<?= e($opt) ?>" <?= ($filters['difficulty'] ?? '') === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
          <?php endforeach; ?>
        </select>
        <label for="habitat" class="mb-0">Habitat contains</label>
        <input type="text" id="habitat" name="habitat" value="<?= e($filters['habitat'] ?? '') ?>">
        <button type="submit" class="btn btn-primary btn-block"><?= icon('search') ?> Search</button>
        <?php if ($filters): ?><a href="<?= e(app_url('species')) ?>" class="btn btn-secondary btn-block">Reset</a><?php endif; ?>
      </form>

      <h2 class="section-label" style="margin-top:var(--space-3);margin-bottom:var(--space-1);">Categories</h2>
      <nav class="side-menu" aria-label="Species categories">
        <a href="<?= e($query(['category' => null])) ?>" class="<?= empty($filters['category']) ? 'active' : '' ?>">All <span class="count"><?= (int) $total ?></span></a>
        <?php foreach ($categoryCounts as $cat => $count): ?>
          <?php if ($count === 0 && ($filters['category'] ?? '') !== $cat) continue; ?>
          <a href="<?= e($query(['category' => $cat])) ?>" class="<?= ($filters['category'] ?? '') === $cat ? 'active' : '' ?>"><?= e($cat) ?> <span class="count"><?= (int) $count ?></span></a>
        <?php endforeach; ?>
      </nav>
    </aside>

    <div>
      <?php if (empty($species)): ?>
        <div class="card"><p class="muted mb-0">No species match these filters. <a href="<?= e(app_url('species')) ?>">Reset</a></p></div>
      <?php else: ?>
        <div class="grid-cards" style="grid-template-columns: repeat(auto-fill, minmax(190px, 1fr));">
          <?php foreach ($species as $s): ?>
            <?php $cover = $covers[(int) $s['id']] ?? null; ?>
            <a class="tile scene <?= e(scene_class('sp' . $s['id'])) ?>" href="<?= e(app_url('species/' . $s['id'])) ?>">
              <?php if ($cover): ?>
                <img src="<?= e(app_url('media/' . $cover . '/thumb')) ?>" alt="" loading="lazy">
              <?php else: ?>
                <span class="tile-icon"><?= icon($categoryIcons[$s['category'] ?? 'Other'] ?? 'fish') ?></span>
              <?php endif; ?>
              <span class="tile-badge badge badge-<?= e($s['status']['label'] === 'Not Seen' ? 'muted' : $s['status']['badge']) ?>"><?= e($s['status']['label']) ?></span>
              <span class="tile-caption">
                <strong><?= e($s['common_name']) ?></strong>
                <span><em><?= e($s['scientific_name'] ?? ($s['category'] ?? '')) ?></em><?= (int) $s['encounter_count'] > 0 ? ' &middot; ' . (int) $s['encounter_count'] . '×' : '' ?></span>
              </span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
