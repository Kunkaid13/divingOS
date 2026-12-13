<?php
$typeIcons = ['Regulator' => 'gauge', 'BCD' => 'gear', 'Dive Computer' => 'clock', 'Wetsuit' => 'user', 'Cylinder' => 'thermo', 'Fins' => 'wave', 'Mask' => 'mask', 'SMB' => 'pin', 'Reel' => 'compass', 'Camera' => 'camera', 'Light' => 'star'];
$dueBadge = ['Overdue' => 'danger', 'Due soon' => 'warning', 'Up to date' => 'success', 'No service record' => 'muted'];
$fmtDate = static fn (?string $d): string => $d ? date('j M Y', strtotime($d)) : '—';
?>
<div class="stack">
  <div class="page-head">
    <div><h1><?= icon('gear') ?> Equipment</h1><p class="page-sub">Manage your gear</p></div>
    <div class="page-actions">
      <?php if (module_on('equipment.maintenance')): ?><a href="<?= e(app_url('maintenance')) ?>" class="btn btn-secondary"><?= icon('tool') ?> Maintenance</a><?php endif; ?>
      <a href="<?= e(app_url('equipment/create')) ?>" class="btn btn-primary"><?= icon('plus') ?> Add equipment</a>
    </div>
  </div>

  <div class="stat-row">
    <div class="stat-tile<?= $statusCounts['Overdue'] ? ' is-alert' : '' ?>"><?= icon('bell') ?><div><div class="value"><?= (int) $statusCounts['Overdue'] ?></div><div class="label">Service overdue</div></div></div>
    <div class="stat-tile<?= $statusCounts['Due soon'] ? ' is-warn' : '' ?>"><?= icon('clock') ?><div><div class="value"><?= (int) $statusCounts['Due soon'] ?></div><div class="label">Due soon</div></div></div>
    <div class="stat-tile"><?= icon('check') ?><div><div class="value"><?= (int) $statusCounts['Up to date'] ?></div><div class="label">Up to date</div></div></div>
    <div class="stat-tile"><?= icon('list') ?><div><div class="value"><?= (int) $statusCounts['No service record'] ?></div><div class="label">No service record</div></div></div>
  </div>

  <?php if (empty($items)): ?>
    <div class="card"><p class="muted mb-0">No equipment yet. <a href="<?= e(app_url('equipment/create')) ?>">Add your first item</a>.</p></div>
  <?php else: ?>
    <div class="grid-cards">
      <?php foreach ($items as $item): ?>
        <?php
        $name = trim(($item['manufacturer'] ?? '') . ' ' . ($item['model'] ?? '')) ?: $item['equipment_type'];
        $cover = $covers[(int) $item['id']] ?? null;
        $due = $item['due_status']['label'];
        ?>
        <div class="card gear-card"<?= $item['status'] !== 'Active' ? ' style="opacity:.72"' : '' ?>>
          <a class="gear-visual" href="<?= e(app_url('equipment/' . $item['id'])) ?>" aria-label="<?= e($name) ?>">
            <?php if ($cover): ?>
              <img src="<?= e(app_url('media/' . $cover . '/thumb')) ?>" alt="" loading="lazy">
            <?php else: ?>
              <?= icon($typeIcons[$item['equipment_type']] ?? 'gear') ?>
            <?php endif; ?>
          </a>
          <div>
            <h3><a href="<?= e(app_url('equipment/' . $item['id'])) ?>" style="color:inherit;"><?= e($name) ?></a></h3>
            <span class="muted" style="font-size:.85rem;"><?= e($item['equipment_type']) ?><?= $item['status'] !== 'Active' ? ' &middot; ' . e($item['status']) : '' ?></span>
          </div>
          <div class="gear-meta">
            <span>Serviced: <?= e($fmtDate($item['latest_service_date'])) ?></span>
            <span>Next: <?= e($fmtDate($item['latest_next_due_date'])) ?></span>
            <span>Used on <?= (int) $item['dive_count'] ?> dive<?= (int) $item['dive_count'] === 1 ? '' : 's' ?></span>
          </div>
          <div class="gear-foot">
            <span class="badge badge-<?= e($dueBadge[$due] ?? 'muted') ?>"><?= e($due) ?></span>
            <span class="row-actions">
              <a href="<?= e(app_url('equipment/' . $item['id'] . '/edit')) ?>" class="icon-btn" title="Edit" aria-label="Edit <?= e($name) ?>"><?= icon('edit') ?></a>
              <form method="post" action="<?= e(app_url('equipment/' . $item['id'] . '/delete')) ?>" onsubmit="return confirm('Delete this equipment item? Maintenance history goes with it.');">
                <?= csrf_field() ?>
                <button type="submit" class="icon-btn danger" title="Delete" aria-label="Delete <?= e($name) ?>"><?= icon('trash') ?></button>
              </form>
            </span>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
