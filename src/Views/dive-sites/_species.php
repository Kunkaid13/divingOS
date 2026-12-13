<?php
/**
 * "Marine life here" card on a dive site. Expects: $site, $siteSpecies,
 * $speciesOptions, $likelihoods.
 */
$groups = [];
foreach ($siteSpecies as $sp) {
    $groups[$sp['likelihood'] ?: 'Other'][] = $sp;
}
$groupLabels = ['Common' => 'Common', 'Occasional' => 'Occasional', 'Seasonal' => 'Seasonal', 'Rare' => 'Rare / special finds', 'Other' => 'Also recorded'];
$seenCount = count(array_filter($siteSpecies, static fn ($sp) => (int) $sp['encounter_count'] > 0));
?>
<div class="card" id="marine-life">
  <div class="section-label">
    <span><?= icon('fish') ?> Marine life here</span>
    <?php if ($siteSpecies): ?><span class="muted" style="letter-spacing:0;text-transform:none;"><?= $seenCount ?> of <?= count($siteSpecies) ?> seen</span><?php endif; ?>
  </div>

  <?php if (!empty($_GET['species_error'])): ?>
    <div class="alert alert-error"><?= e($_GET['species_error']) ?></div>
  <?php elseif (isset($_GET['species_added'])): ?>
    <div class="alert alert-success"><?= (int) $_GET['species_added'] ?> species added.</div>
  <?php endif; ?>

  <?php if (!$siteSpecies): ?>
    <p class="muted">No species listed for this site yet. Add the animals you could see here, and each one links to its species page.</p>
  <?php else: ?>
    <div class="table-scroll">
      <table>
        <colgroup><col><col style="width:130px;"><col style="width:170px;"><col style="width:60px;"></colgroup>
        <tbody>
        <?php foreach ($groupLabels as $key => $label): ?>
          <?php if (empty($groups[$key])) { continue; } ?>
          <tr><th colspan="4" style="padding-top:var(--space-3);font-size:.8rem;color:var(--color-text-muted);"><?= e($label) ?> (<?= count($groups[$key]) ?>)</th></tr>
          <?php foreach ($groups[$key] as $sp): ?>
            <tr>
              <td>
                <a href="<?= e(app_url('species/' . $sp['id'])) ?>"><strong><?= e($sp['common_name']) ?></strong></a>
                <?php if ($sp['scientific_name']): ?><br><em class="muted" style="font-size:.8rem;"><?= e($sp['scientific_name']) ?></em><?php endif; ?>
              </td>
              <td class="muted" style="font-size:.85rem;"><?= e((string) $sp['category']) ?></td>
              <td>
                <?php if ((int) $sp['seen_here'] > 0): ?>
                  <span class="badge badge-success">Seen here<?= (int) $sp['seen_here'] > 1 ? ' ×' . (int) $sp['seen_here'] : '' ?></span>
                <?php elseif ((int) $sp['encounter_count'] > 0): ?>
                  <span class="badge badge-active">Seen elsewhere</span>
                <?php elseif ((int) $sp['is_wanted'] === 1): ?>
                  <span class="badge badge-warning">Wanted</span>
                <?php else: ?>
                  <span class="badge badge-muted">Not seen yet</span>
                <?php endif; ?>
              </td>
              <td style="text-align:right;">
                <form method="post" action="<?= e(app_url('dive-sites/' . $site['id'] . '/species/' . $sp['link_id'] . '/delete')) ?>" style="margin:0;display:inline;">
                  <?= csrf_field() ?>
                  <button type="submit" class="icon-btn danger" title="Remove from this site" aria-label="Remove <?= e($sp['common_name']) ?> from this site"><?= icon('trash') ?></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <form method="post" action="<?= e(app_url('dive-sites/' . $site['id'] . '/species')) ?>" class="row" style="gap:var(--space-2);align-items:flex-end;margin-top:var(--space-3);flex-wrap:wrap;">
    <?= csrf_field() ?>
    <div style="flex:2;min-width:220px;">
      <label for="species_name">Add species</label>
      <input type="text" id="species_name" name="species_name" list="species-options" placeholder="e.g. Potato bass; Leopard whipray" required>
      <datalist id="species-options">
        <?php foreach ($speciesOptions as $opt): ?>
          <option value="<?= e($opt['common_name']) ?>"><?= e((string) $opt['scientific_name']) ?></option>
        <?php endforeach; ?>
      </datalist>
    </div>
    <div style="flex:1;min-width:150px;">
      <label for="likelihood">How likely</label>
      <select id="likelihood" name="likelihood">
        <option value="">—</option>
        <?php foreach ($likelihoods as $l): ?><option value="<?= e($l) ?>"><?= e($l) ?></option><?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn btn-primary"><?= icon('plus') ?> Add</button>
  </form>
  <p class="muted mb-0" style="font-size:.8rem;margin-top:var(--space-2);">Separate several names with semicolons. Names not in the catalogue are added as your own species.</p>
</div>
