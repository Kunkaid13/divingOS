<?php
$groupLabels = \DivingOS\Modules\AppImport\AppImportService::GROUPS;
$paths = ['dives' => 'dives', 'sites' => 'dive-sites', 'trips' => 'trips', 'species' => 'species', 'bucket' => 'bucket-list',
    'gear' => 'equipment', 'certifications' => 'certifications', 'goals' => 'goals'];
?>
<div class="stack">
  <div class="page-head">
    <div><h1><?= icon('check') ?> App import finished</h1></div>
    <div class="page-actions"><a href="<?= e(app_url('app-import')) ?>" class="btn btn-secondary">Import another file</a></div>
  </div>

  <div class="alert alert-success">
    <?= (int) $result['totals']['new'] ?> added, <?= (int) $result['totals']['updated'] ?> updated, <?= (int) $result['totals']['unchanged'] ?> already up to date<?= $result['totals']['skipped'] > 0 ? ', ' . (int) $result['totals']['skipped'] . ' left out' : '' ?>.
  </div>

  <?php if ($result['warnings']): ?>
    <div class="alert alert-warning">
      <strong>Worth checking:</strong>
      <ul class="mb-0" style="padding-left:1.1rem;"><?php foreach ($result['warnings'] as $w): ?><li><?= e($w) ?></li><?php endforeach; ?></ul>
    </div>
  <?php endif; ?>

  <div class="card">
    <div class="table-scroll"><table>
      <thead><tr><th>Section</th><th>Added</th><th>Updated</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($groupLabels as $key => $label): $entities = $result['groups'][$key]; if (!$entities) continue; ?>
        <tr>
          <td><strong><?= e($label) ?></strong></td>
          <td class="readout"><?= array_sum(array_column($entities, 'new')) ?></td>
          <td class="readout"><?= array_sum(array_column($entities, 'updated')) ?></td>
          <td><a href="<?= e(app_url($paths[$key])) ?>">Open</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
</div>
