<?php
$rows = $preview['rows'];
$valid = array_filter($rows, static fn ($r) => $r['errors'] === []);
$new = array_filter($valid, static fn ($r) => $r['match'] === null);
$matches = array_filter($valid, static fn ($r) => $r['match'] !== null);
$problems = count($rows) - count($valid);
$byCategory = [];
foreach ($valid as $r) {
    $byCategory[$r['category'] ?? 'Other'] = ($byCategory[$r['category'] ?? 'Other'] ?? 0) + 1;
}
arsort($byCategory);
?>
<div class="stack">
  <div class="page-head">
    <div>
      <h1><?= icon('upload') ?> Review species</h1>
      <p class="page-sub"><?= e($preview['filename']) ?> &middot; nothing has been added yet</p>
    </div>
  </div>

  <div class="stat-row">
    <div class="stat-tile"><?= icon('fish') ?><div><div class="value"><?= count($rows) ?></div><div class="label">Found</div></div></div>
    <div class="stat-tile"><?= icon('plus') ?><div><div class="value"><?= count($new) ?></div><div class="label">New species</div></div></div>
    <div class="stat-tile<?= $matches ? ' is-warn' : '' ?>"><?= icon('list') ?><div><div class="value"><?= count($matches) ?></div><div class="label">Already known</div></div></div>
    <div class="stat-tile<?= $problems ? ' is-alert' : '' ?>"><?= icon('target') ?><div><div class="value"><?= $problems ?></div><div class="label">Can't import</div></div></div>
  </div>

  <?php if ($byCategory): ?>
    <p class="muted mb-0" style="font-size:.9rem;">
      <?php foreach ($byCategory as $cat => $n): ?><span class="badge badge-muted" style="margin-right:4px;"><?= e($cat) ?> <?= (int) $n ?></span><?php endforeach; ?>
    </p>
  <?php endif; ?>

  <form method="post" action="<?= e(app_url('species/import/' . $token . '/commit')) ?>" class="stack">
    <?= csrf_field() ?>

    <?php if ($matches): ?>
      <div class="card">
        <h2 class="section-label">Species you already have</h2>
        <p class="muted" style="font-size:.9rem;">Matched by name, other name or scientific name. Catalogue species can't be edited, but they can still go on your wanted list and be linked to your dive sites.</p>
        <label style="display:flex;gap:8px;align-items:center;font-weight:400;"><input type="radio" name="existing" value="fill" checked style="width:auto;"> Fill in empty details on your own species, and apply wanted and dive sites (nothing you've written is overwritten)</label>
        <label style="display:flex;gap:8px;align-items:center;font-weight:400;"><input type="radio" name="existing" value="skip" style="width:auto;"> Skip them</label>
      </div>
    <?php endif; ?>

    <div class="card">
      <div class="section-label">
        <span>Species</span>
        <label style="display:flex;gap:6px;align-items:center;font-weight:400;letter-spacing:0;text-transform:none;margin:0;">
          <input type="checkbox" id="toggle-all" checked style="width:auto;"> Select all
        </label>
      </div>
      <div class="table-scroll">
        <table>
          <thead>
            <tr><th style="width:40px;"></th><th>Name</th><th>Category</th><th>Depth</th><th>Dive sites</th><th>Status</th></tr>
          </thead>
          <tbody>
          <?php foreach ($rows as $i => $row): ?>
            <?php $ok = $row['errors'] === []; ?>
            <tr<?= $ok ? '' : ' style="opacity:.6;"' ?>>
              <td><input type="checkbox" class="row-check" name="rows[]" value="<?= (int) $i ?>" <?= $ok ? 'checked' : 'disabled' ?> style="width:auto;" aria-label="Import <?= e($row['common_name'] ?: 'row ' . ($i + 1)) ?>"></td>
              <td style="max-width:380px;">
                <strong><?= $row['common_name'] !== '' ? e($row['common_name']) : '<span class="muted">(no name)</span>' ?></strong>
                <?php if ($row['scientific_name']): ?> <em class="muted" style="font-size:.85rem;"><?= e($row['scientific_name']) ?></em><?php endif; ?>
                <?php if ($row['is_group']): ?> <span class="badge badge-muted">Group</span><?php endif; ?>
                <?php if ($row['wanted']): ?> <span class="badge badge-planned">Wanted</span><?php endif; ?>
                <?php if (!empty($row['description'])): ?><br><span class="muted" style="font-size:.8rem;"><?= e(mb_strimwidth((string) $row['description'], 0, 70, '…')) ?></span><?php endif; ?>
                <?php foreach ($row['warnings'] as $w): ?><br><span class="muted" style="font-size:.8rem;">⚠ <?= e($w) ?></span><?php endforeach; ?>
              </td>
              <td><?= e((string) $row['category']) ?><?php if ($row['category_guessed']): ?> <span class="muted" style="font-size:.8rem;">(guessed)</span><?php endif; ?></td>
              <td class="readout"><?php
                $min = $row['depth_range_min_m']; $max = $row['depth_range_max_m'];
                echo $min === null && $max === null ? '<span class="muted">—</span>' : e(trim(($min !== null ? rtrim(rtrim(number_format((float) $min, 1), '0'), '.') : '') . '–' . ($max !== null ? rtrim(rtrim(number_format((float) $max, 1), '0'), '.') : ''), '–') . ' m');
              ?></td>
              <td style="font-size:.85rem;white-space:nowrap;">
                <?php if ($row['dive_sites'] === []): ?><span class="muted">—</span><?php endif; ?>
                <?php foreach ($row['dive_sites'] as $site): ?>
                  <?php if ($site['site'] !== null): ?>
                    <a href="<?= e(app_url('dive-sites/' . $site['site']['id'])) ?>" target="_blank" rel="noopener"><?= e($site['site']['name']) ?></a><?= $site['likelihood'] ? ' <span class="muted">(' . e(strtolower($site['likelihood'])) . ')</span>' : '' ?><br>
                  <?php else: ?>
                    <span class="muted" title="No dive site with this name — it will be skipped"><s><?= e($site['name']) ?></s> not found</span><br>
                  <?php endif; ?>
                <?php endforeach; ?>
              </td>
              <td>
                <?php if (!$ok): ?>
                  <span class="badge badge-danger"><?= e(implode('; ', $row['errors'])) ?></span>
                <?php elseif ($row['match'] !== null): ?>
                  <span class="badge badge-warning"><?= $row['match']['own'] ? 'Yours' : 'In catalogue' ?></span>
                  <br><a href="<?= e(app_url('species/' . $row['match']['id'])) ?>" style="font-size:.8rem;" target="_blank" rel="noopener"><?= e($row['match']['name']) ?></a>
                <?php else: ?>
                  <span class="badge badge-success">New</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="row" style="gap:var(--space-2);">
      <button type="submit" class="btn btn-primary"><?= icon('check') ?> Import selected species</button>
      <button type="submit" class="btn btn-secondary" formaction="<?= e(app_url('species/import/' . $token . '/cancel')) ?>" formnovalidate>Cancel</button>
    </div>
  </form>
</div>

<script>
  (function () {
    var all = document.getElementById('toggle-all');
    if (!all) return;
    all.addEventListener('change', function () {
      document.querySelectorAll('.row-check:not(:disabled)').forEach(function (box) { box.checked = all.checked; });
    });
  })();
</script>
