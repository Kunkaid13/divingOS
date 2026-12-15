<?php
$groupLabels = \DivingOS\Modules\AppImport\AppImportService::GROUPS;
$totals = $preview['totals'];
$exported = !empty($preview['exported_at']) ? strtotime((string) $preview['exported_at']) : false;
$nothing = $totals['new'] + $totals['updated'] === 0;
?>
<div class="stack">
  <div class="page-head">
    <div>
      <h1><?= icon('upload') ?> Review app import</h1>
      <p class="page-sub"><?= e($preview['filename']) ?><?= $exported ? ' &middot; exported ' . e(date('j M Y, H:i', $exported)) : '' ?> &middot; nothing has been saved yet</p>
    </div>
  </div>

  <?php if ($nothing): ?>
    <div class="alert alert-success">Everything in this file is already on the website.</div>
  <?php endif; ?>

  <?php if ($preview['warnings']): ?>
    <div class="alert alert-warning">
      <strong>Worth checking:</strong>
      <ul class="mb-0" style="padding-left:1.1rem;">
        <?php foreach (array_slice($preview['warnings'], 0, 10) as $w): ?><li><?= e($w) ?></li><?php endforeach; ?>
        <?php if (count($preview['warnings']) > 10): ?><li>and <?= count($preview['warnings']) - 10 ?> more</li><?php endif; ?>
      </ul>
    </div>
  <?php endif; ?>

  <form method="post" action="<?= e(app_url('app-import/' . $token . '/commit')) ?>" class="stack">
    <?= csrf_field() ?>

    <div class="card">
      <h2 class="section-label">What to import</h2>
      <div class="table-scroll"><table>
        <thead><tr><th>Section</th><th>New</th><th>Updated</th><th>Already here</th><th>Left out</th></tr></thead>
        <tbody>
        <?php foreach ($groupLabels as $key => $label): $entities = $preview['groups'][$key]; if (!$entities) continue; ?>
          <tr>
            <th colspan="5">
              <label style="display:flex;gap:8px;align-items:center;margin:0;">
                <input type="checkbox" name="groups[]" value="<?= e($key) ?>" checked style="width:auto;"> <?= e($label) ?>
              </label>
            </th>
          </tr>
          <?php foreach ($entities as $c): ?>
            <tr>
              <td style="padding-left:32px;white-space:normal;">
                <?= e(ucfirst($c['label'])) ?>
                <?php if ($c['names']): ?>
                  <br><span class="muted" style="font-size:.8rem;"><?= e(implode(' · ', $c['names'])) ?><?= $c['new'] > count($c['names']) ? ' …' : '' ?></span>
                <?php endif; ?>
              </td>
              <?php foreach (['new', 'updated', 'unchanged', 'skipped'] as $k): ?>
                <td class="readout"><?= $c[$k] > 0 ? (int) $c[$k] : '<span class="muted">—</span>' ?></td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

    <div class="card">
      <h2 class="section-label">If a record was changed in both places</h2>
      <label style="display:flex;gap:8px;align-items:flex-start;font-weight:400;">
        <input type="checkbox" name="phone_wins" value="1" style="width:auto;margin-top:4px;">
        <span>Use the phone's version. Left unticked, the website's version is kept and only its empty fields are filled in.</span>
      </label>
    </div>

    <div class="row" style="gap:var(--space-2);">
      <button type="submit" class="btn btn-primary"><?= icon('check') ?> Import</button>
      <button type="submit" class="btn btn-secondary" formaction="<?= e(app_url('app-import/' . $token . '/cancel')) ?>" formnovalidate>Cancel</button>
    </div>
  </form>
</div>
