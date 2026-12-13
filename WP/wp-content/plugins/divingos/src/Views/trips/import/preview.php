<?php
$d = $preview['data'];
$t = $d['trip'];
$fmtMoney = static fn ($v) => 'R ' . number_format((float) $v, 2, ',', ' ');
$labels = [
    'name' => 'Trip name', 'status' => 'Status', 'start_date' => 'Start', 'end_date' => 'End', 'destination' => 'Destination',
    'region' => 'Region', 'country' => 'Country', 'travel_companions' => 'Companions', 'dive_operator' => 'Dive operator',
    'trip_reason' => 'Why this trip', 'dream_dive' => 'Dream dive', 'primary_quest' => 'Primary quest',
];
$money = ['flight_cost', 'emergency_fund_amount', 'current_savings'];
$otherCount = count(array_diff_key($t, $labels));
$parts = [
    'details' => ['Trip details', count($t)],
    'destinations' => ['Destination options', count($d['destinations'])],
    'sites' => ['Dive sites', count($d['sites'])],
    'accommodation' => ['Accommodation options', count($d['accommodation'])],
    'budget' => ['Budget and costs', count($d['budget']) + count($d['costs'])],
    'gear' => ['Gear', count($d['gear'])],
    'packing' => ['Packing list', count($d['packing'])],
    'checklist' => ['Extra checklist steps', count($d['checklist'])],
];
$yes = static fn ($v) => $v ? 'yes' : 'no';
?>
<div class="stack">
  <div class="page-head">
    <div>
      <h1><?= icon('upload') ?> Review trip plan</h1>
      <p class="page-sub"><?= e($preview['filename']) ?> &middot; nothing has been saved yet</p>
    </div>
  </div>

  <?php if ($d['warnings']): ?>
    <div class="alert alert-warning">
      <strong>Some lines weren't used:</strong>
      <?= e(implode(' · ', array_slice($d['warnings'], 0, 12))) ?><?= count($d['warnings']) > 12 ? ' …' : '' ?>
    </div>
  <?php endif; ?>

  <form method="post" action="<?= e(app_url('trips/import/' . $token . '/commit')) ?>" class="stack">
    <?= csrf_field() ?>

    <div class="card">
      <h2 class="section-label">Import into</h2>
      <select name="target" style="max-width:520px;">
        <option value="new" <?= $selectedTrip === 0 ? 'selected' : '' ?>>A new trip<?= !empty($t['name']) ? ': ' . e($t['name']) : '' ?></option>
        <?php foreach ($trips as $trip): ?>
          <option value="<?= (int) $trip['id'] ?>" <?= $selectedTrip === (int) $trip['id'] ? 'selected' : '' ?>>Existing trip: <?= e($trip['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <p class="muted mb-0" style="font-size:.85rem;margin-top:var(--space-1);">An existing trip only gets its empty fields filled in, and items it doesn't already have.</p>
    </div>

    <div class="card">
      <h2 class="section-label">What to import</h2>
      <div class="grid-cards" style="grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:var(--space-1);">
        <?php foreach ($parts as $key => [$label, $count]): ?>
          <label style="display:flex;gap:8px;align-items:center;font-weight:400;<?= $count === 0 ? 'opacity:.5;' : '' ?>">
            <input type="checkbox" name="parts[]" value="<?= e($key) ?>" <?= $count > 0 ? 'checked' : 'disabled' ?> style="width:auto;">
            <?= e($label) ?> <span class="badge badge-muted"><?= (int) $count ?></span>
          </label>
        <?php endforeach; ?>
      </div>
    </div>

    <?php if ($t): ?>
      <div class="card">
        <h2 class="section-label"><?= icon('plane') ?> Trip details</h2>
        <div class="table-scroll"><table>
          <tbody>
          <?php foreach ($labels as $field => $label): if (!isset($t[$field])) continue; ?>
            <tr><th style="width:200px;"><?= e($label) ?></th><td style="white-space:pre-wrap;"><?= e((string) $t[$field]) ?></td></tr>
          <?php endforeach; ?>
          <?php foreach ($money as $field): if (!isset($t[$field])) continue; ?>
            <tr><th><?= e(ucfirst(str_replace(['_amount', '_'], ['', ' '], $field))) ?></th><td class="readout"><?= e($fmtMoney($t[$field])) ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
        <?php $rest = array_diff_key($t, $labels, array_flip($money)); if ($rest): ?>
          <p class="muted mb-0" style="font-size:.85rem;">Also: <?= e(implode(', ', array_map(static fn ($k) => str_replace('_', ' ', $k), array_keys($rest)))) ?>.</p>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if ($d['destinations']): ?>
      <div class="card">
        <h2 class="section-label"><?= icon('compass') ?> Destination options</h2>
        <div class="table-scroll"><table>
          <thead><tr><th>Name</th><th>Dive</th><th>Marine life</th><th>Conditions</th><th>Travel</th><th>Cost</th><th>Safety</th><th>Stay</th><th>Bucket list</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($d['destinations'] as $o): ?>
            <tr>
              <td><strong><?= e($o['name']) ?></strong></td>
              <?php foreach (['dive_quality_rating', 'marine_life_rating', 'conditions_rating', 'travel_difficulty_rating', 'cost_rating', 'safety_rating', 'accommodation_rating', 'bucket_list_value_rating'] as $f): ?>
                <td class="readout"><?= isset($o[$f]) ? (int) $o[$f] : '<span class="muted">—</span>' ?></td>
              <?php endforeach; ?>
              <td><?= !empty($o['is_selected']) ? '<span class="badge badge-success">Chosen</span>' : '' ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
    <?php endif; ?>

    <?php if ($d['sites']): ?>
      <div class="card">
        <h2 class="section-label"><?= icon('pin') ?> Dive sites</h2>
        <div class="table-scroll"><table>
          <thead><tr><th>Site</th><th>Type</th><th>Depth</th><th>Difficulty</th><th>Signature species</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($d['sites'] as $s): ?>
            <tr>
              <td><strong><?= e($s['name']) ?></strong><?php if ($s['linked']): ?><br><span class="muted" style="font-size:.8rem;">Linked to your site <a href="<?= e(app_url('dive-sites/' . $s['linked']['id'])) ?>" target="_blank" rel="noopener"><?= e($s['linked']['name']) ?></a></span><?php endif; ?></td>
              <td><?= e((string) ($s['dive_type'] ?? '—')) ?></td>
              <td class="readout"><?= isset($s['max_depth_m']) ? e((string) (float) $s['max_depth_m']) . ' m' : '<span class="muted">—</span>' ?></td>
              <td><?= e((string) ($s['difficulty_level'] ?? '—')) ?></td>
              <td style="font-size:.85rem;"><?= e(mb_strimwidth((string) ($s['signature_species'] ?? ''), 0, 80, '…')) ?></td>
              <td><?= !empty($s['is_selected']) ? '<span class="badge badge-success">On the plan</span>' : '' ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
    <?php endif; ?>

    <?php if ($d['accommodation']): ?>
      <div class="card">
        <h2 class="section-label"><?= icon('list') ?> Accommodation options</h2>
        <div class="table-scroll"><table>
          <thead><tr><th>Name</th><th>Type</th><th>Price</th><th>Dive package</th><th>Kitchen</th><th>Breakfast</th><th>Distance</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($d['accommodation'] as $a): ?>
            <tr>
              <td><strong><?= e($a['name']) ?></strong></td>
              <td><?= e((string) ($a['type'] ?? 'Resort')) ?></td>
              <td class="readout"><?= isset($a['price']) ? e($fmtMoney($a['price'])) : '<span class="muted">—</span>' ?></td>
              <td><?= $yes(!empty($a['dive_package_included'])) ?></td>
              <td><?= $yes(!empty($a['kitchen_available'])) ?></td>
              <td><?= $yes(!empty($a['breakfast_included'])) ?></td>
              <td><?= e((string) ($a['distance_to_dive_sites'] ?? '')) ?></td>
              <td><?= !empty($a['is_selected']) ? '<span class="badge badge-success">Chosen</span>' : '' ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
    <?php endif; ?>

    <?php if ($d['budget'] || $d['costs']): ?>
      <div class="card">
        <h2 class="section-label"><?= icon('chart') ?> Budget</h2>
        <?php if ($d['budget']): ?>
          <div class="table-scroll"><table>
            <thead><tr><th>Category</th><th>Planned</th></tr></thead>
            <tbody>
            <?php foreach ($d['budget'] as $cat => $amount): ?>
              <tr><td><?= e($cat) ?></td><td class="readout"><?= e($fmtMoney($amount)) ?></td></tr>
            <?php endforeach; ?>
            <tr><th>Total</th><th class="readout"><?= e($fmtMoney(array_sum($d['budget']))) ?></th></tr>
            </tbody>
          </table></div>
        <?php endif; ?>
        <?php if ($d['costs']): ?>
          <h3 style="font-size:.95rem;margin-top:var(--space-2);">Spending already done</h3>
          <div class="table-scroll"><table>
            <thead><tr><th>Date</th><th>Category</th><th>Description</th><th>Amount</th></tr></thead>
            <tbody>
            <?php foreach ($d['costs'] as $c): ?>
              <tr><td><?= e((string) ($c['cost_date'] ?? '—')) ?></td><td><?= e($c['category']) ?></td><td><?= e((string) ($c['description'] ?? '')) ?></td><td class="readout"><?= e($fmtMoney($c['amount'])) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
          </table></div>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if ($d['gear'] || $d['packing'] || $d['checklist']): ?>
      <div class="grid-cards" style="grid-template-columns:repeat(auto-fit,minmax(280px,1fr));">
        <?php if ($d['gear']): ?>
          <div class="card">
            <h2 class="section-label"><?= icon('gear') ?> Gear</h2>
            <ul class="mb-0" style="padding-left:1.1rem;">
              <?php foreach ($d['gear'] as $g): ?>
                <li><?= e($g['item_name']) ?> <span class="muted" style="font-size:.85rem;">· <?= e(['owned' => 'Own', 'rent' => 'Rent', 'purchase' => 'Buy before trip'][$g['status']]) ?><?= $g['equipment'] ? ' — your ' . e($g['equipment']['name']) : '' ?></span></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>
        <?php if ($d['packing']): ?>
          <div class="card">
            <h2 class="section-label"><?= icon('check') ?> Packing list</h2>
            <ul class="mb-0" style="padding-left:1.1rem;"><?php foreach ($d['packing'] as $p): ?><li><?= e($p) ?></li><?php endforeach; ?></ul>
          </div>
        <?php endif; ?>
        <?php if ($d['checklist']): ?>
          <div class="card">
            <h2 class="section-label"><?= icon('list') ?> Extra checklist steps</h2>
            <ul class="mb-0" style="padding-left:1.1rem;"><?php foreach ($d['checklist'] as $c): ?><li><?= e($c['item_text']) ?> <span class="muted" style="font-size:.85rem;">· <?= e((string) $c['section']) ?></span></li><?php endforeach; ?></ul>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <div class="row" style="gap:var(--space-2);">
      <button type="submit" class="btn btn-primary"><?= icon('check') ?> Import plan</button>
      <button type="submit" class="btn btn-secondary" formaction="<?= e(app_url('trips/import/' . $token . '/cancel')) ?>" formnovalidate>Cancel</button>
    </div>
  </form>
</div>
