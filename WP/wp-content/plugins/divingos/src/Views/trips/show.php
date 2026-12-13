<?php
use DivingOS\Core\Http\View;

$fmt = static fn ($value, string $suffix = '') => $value === null || $value === '' ? '—' : e((string) $value) . $suffix;
$money = static fn (float $amount) => number_format($amount, 2) . ' ' . e($currency);
?>
<div class="stack">
  <div class="row" style="justify-content:space-between;align-items:center;">
    <div>
      <h1 class="mt-0"><?= e($trip['name']) ?></h1>
      <span class="badge badge-<?= $trip['status'] === 'Completed' ? 'active' : ($trip['status'] === 'Cancelled' ? 'disabled' : 'planned') ?>"><?= e($trip['status']) ?></span>
    </div>
    <div class="row">
      <a href="<?= e(app_url('trips/' . $trip['id'] . '/album')) ?>" class="btn btn-secondary">📖 Expedition Album</a>
      <a href="<?= e(app_url('trips/import') . '?trip=' . $trip['id']) ?>" class="btn btn-secondary"><?= icon('upload') ?> Import plan</a>
      <a href="<?= e(app_url('trips/' . $trip['id'] . '/edit')) ?>" class="btn btn-secondary">Edit</a>
      <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/delete')) ?>" onsubmit="return confirm('Delete this trip? Dives linked to it will keep their own records but lose the trip link.');" style="margin:0;">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-secondary" style="color:var(--color-danger);">Delete</button>
      </form>
    </div>
  </div>

  <?php if (!empty($_GET['imported'])): ?>
    <?php
      $labels = ['details' => 'trip details', 'destinations' => 'destination options', 'sites' => 'dive sites', 'accommodation' => 'accommodation options', 'budget' => 'budget amounts', 'costs' => 'costs', 'gear' => 'gear items', 'packing' => 'packing items', 'checklist' => 'checklist steps'];
      $bits = [];
      foreach ($labels as $k => $label) {
          if ((int) ($_GET[$k] ?? 0) > 0) {
              $bits[] = (int) $_GET[$k] . ' ' . $label;
          }
      }
    ?>
    <div class="alert alert-success"><?= !empty($_GET['created']) ? 'Trip created from your plan' : 'Plan imported' ?><?= $bits ? ': ' . e(implode(', ', $bits)) : ' — nothing new to add' ?>.</div>
  <?php endif; ?>

  <?php if (!empty($_GET['shared'])): ?>
    <div class="alert alert-success">Shared to your feed.</div>
  <?php endif; ?>
  <?php if (!empty($_GET['share_error'])): ?>
    <div class="alert alert-error"><?= e($_GET['share_error']) ?></div>
  <?php endif; ?>

<?php if (module_on('social.feed')): ?>
  <details class="card">
    <summary style="cursor:pointer;font-weight:600;">📣 Share this trip to your feed</summary>
    <form method="post" action="<?= e(app_url('feed/share')) ?>" style="margin-top: var(--space-2);">
      <?= csrf_field() ?>
      <input type="hidden" name="post_type" value="trip">
      <input type="hidden" name="entity_id" value="<?= (int) $trip['id'] ?>">
      <input type="hidden" name="redirect_to" value="<?= e(app_url('trips/' . $trip['id'])) ?>">
      <p class="muted" style="margin-top:0;">Shares the destination, dates, dive count and debrief rating — <strong>never</strong> costs, insurance, or travel document details.</p>
      <div class="form-group">
        <label for="caption">Add a caption (optional)</label>
        <input type="text" id="caption" name="caption" placeholder="How was the trip?">
      </div>
      <div class="row">
        <div class="form-group">
          <label for="visibility">Who can see this</label>
          <select id="visibility" name="visibility">
            <option value="public">Public — Global Feed</option>
            <option value="friends">Friends only</option>
          </select>
        </div>
        <div class="form-group" style="align-self:flex-end;">
          <button type="submit" class="btn btn-sm btn-primary">Share</button>
        </div>
      </div>
    </form>
  </details>
  <?php endif; ?>

  <div class="card">
    <h2 class="mt-0">Summary</h2>
    <div class="stat-row">
      <div class="stat-tile"><div class="value"><?= (int) $summary['dive_count'] ?></div><div class="label">Dives</div></div>
      <div class="stat-tile"><div class="value"><?= (int) $summary['bottom_time_minutes'] ?></div><div class="label">Bottom time (min)</div></div>
      <div class="stat-tile"><div class="value"><?= (int) $summary['sites_visited'] ?></div><div class="label">Sites visited</div></div>
      <div class="stat-tile"><div class="value"><?= $money($summary['total_cost']) ?></div><div class="label">Total cost</div></div>
      <div class="stat-tile"><div class="value"><?= (int) $summary['media_count'] ?></div><div class="label">Photos/videos</div></div>
      <div class="stat-tile"><div class="value"><?= (int) $summary['species_encountered'] ?></div><div class="label">Species encountered</div></div>
    </div>
  </div>

  <div class="card">
    <div class="row" style="justify-content:space-between;align-items:center;">
      <h2 class="mt-0">Planning checklist</h2>
      <span class="badge badge-<?= $planningProgress['percent'] >= 100 ? 'active' : 'planned' ?>"><?= (int) $planningProgress['done'] ?> / <?= (int) $planningProgress['total'] ?> done</span>
    </div>

    <?php foreach ($planningSections as $section): ?>
      <?php $items = $planningItems[$section] ?? []; ?>
      <?php if (empty($items)) continue; ?>
      <h3><?= e($section) ?></h3>
      <ul style="list-style:none;padding:0;margin-bottom:var(--space-2);">
        <?php foreach ($items as $item): ?>
          <li class="row" style="align-items:center;justify-content:space-between;padding:4px 0;">
            <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/planning/' . $item['id'] . '/toggle')) ?>" style="margin:0;">
              <?= csrf_field() ?>
              <label style="font-weight:400;cursor:pointer;">
                <input type="checkbox" onchange="this.form.submit()" <?= $item['is_done'] ? 'checked' : '' ?>>
                <span style="<?= $item['is_done'] ? 'text-decoration:line-through;color:var(--color-text-muted);' : '' ?>"><?= e($item['item_text']) ?></span>
              </label>
            </form>
            <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/planning/' . $item['id'] . '/delete')) ?>" style="margin:0;">
              <?= csrf_field() ?>
              <button type="submit" class="btn btn-sm btn-secondary">Remove</button>
            </form>
          </li>
        <?php endforeach; ?>
      </ul>

      <?php if ($section === 'Destination & Goals' && !empty($diveHistory)): ?>
        <div style="margin:0 0 var(--space-3) var(--space-2);padding-left:var(--space-3);border-left:2px solid var(--color-border);">
          <p class="muted" style="margin-bottom:var(--space-1);">Your past dives near <?= e($trip['destination']) ?>:</p>
          <?php foreach ($diveHistory as $pastDive): ?>
            <div class="readout" style="font-size:0.85rem;">
              <?= module_link('dive.logging', 'dives/' . $pastDive['id'], '#' . ($pastDive['dive_number'] ?? $pastDive['id'])) ?>
              — <?= e($pastDive['dive_date']) ?> — <?= e($pastDive['dive_site_name']) ?><?= $pastDive['max_depth_m'] !== null ? ', ' . e($pastDive['max_depth_m']) . ' m' : '' ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    <?php endforeach; ?>

    <h3>Add a checklist item</h3>
    <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/planning')) ?>" class="row">
      <?= csrf_field() ?>
      <div class="form-group">
        <label for="planning_section">Section</label>
        <select id="planning_section" name="section">
          <?php foreach ($planningSections as $section): ?><option value="<?= e($section) ?>"><?= e($section) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="form-group" style="flex:1;">
        <label for="planning_item_text">Item</label>
        <input type="text" id="planning_item_text" name="item_text" placeholder="e.g. Book airport transfer">
      </div>
      <div class="form-group" style="align-self:flex-end;">
        <button type="submit" class="btn btn-primary btn-sm">Add</button>
      </div>
    </form>
  </div>

  <div class="card" id="destinations">
    <h2 class="mt-0">Destination selection</h2>
    <?php if (!empty($destinationOptions)): ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Destination</th><th>Dive</th><th>Marine life</th><th>Conditions</th><th>Travel</th><th>Cost</th><th>Safety</th><th>Stay</th><th>Bucket list</th><th></th><th></th></tr></thead>
        <tbody>
          <?php foreach ($destinationOptions as $opt): ?>
            <tr<?= $opt['is_selected'] ? ' style="font-weight:600;"' : '' ?>>
              <td><?= e($opt['name']) ?><?= $opt['is_selected'] ? ' <span class="badge badge-active">Selected</span>' : '' ?></td>
              <?php foreach ($destinationRatingFields as $field): ?>
                <td class="readout"><?= $fmt($opt[$field]) ?></td>
              <?php endforeach; ?>
              <td>
                <?php if (!$opt['is_selected']): ?>
                <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/destinations/' . $opt['id'] . '/select')) ?>" style="margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-sm btn-secondary">Select</button>
                </form>
                <?php endif; ?>
              </td>
              <td>
                <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/destinations/' . $opt['id'] . '/delete')) ?>" style="margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-sm btn-secondary">Delete</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php else: ?>
      <p class="muted">No candidate destinations compared yet.</p>
    <?php endif; ?>
    <h3>Add a candidate destination</h3>
    <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/destinations')) ?>">
      <?= csrf_field() ?>
      <div class="row">
        <div class="form-group" style="flex:1;"><label>Name *</label><input type="text" name="name" required></div>
        <div class="form-group"><label>Best time to visit</label><input type="text" name="best_time_to_visit"></div>
      </div>
      <div class="row">
        <?php foreach ($destinationRatingFields as $field): ?>
          <div class="form-group">
            <label for="dest_<?= e($field) ?>"><?= e(ucwords(str_replace(['_rating', '_'], ['', ' '], $field))) ?> (1-10)</label>
            <input type="text" id="dest_<?= e($field) ?>" name="<?= e($field) ?>" style="width:60px;">
          </div>
        <?php endforeach; ?>
      </div>
      <div class="form-group"><label>Notes</label><textarea name="notes" rows="2"></textarea></div>
      <button type="submit" class="btn btn-primary btn-sm">Add destination</button>
    </form>
  </div>

  <div class="card" id="sites">
    <h2 class="mt-0">Dive site research</h2>
    <?php if (!empty($candidateSites)): ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Site</th><th>Type</th><th>Depth</th><th>Min cert.</th><th>Marine life</th><th>History</th><th></th><th></th></tr></thead>
        <tbody>
          <?php foreach ($candidateSites as $site): ?>
            <tr<?= $site['is_selected'] ? ' style="font-weight:600;"' : '' ?>>
              <td>
                <?= e($site['name']) ?><?= $site['is_selected'] ? ' <span class="badge badge-active">Selected</span>' : '' ?>
                <?php if (!empty($site['linked_dive_site_name'])): ?><br><span class="muted" style="font-size:0.8rem;">→ <?= module_link('dive.sites', 'dive-sites/' . $site['linked_dive_site_id'], (string) $site['linked_dive_site_name'], 'class="muted"') ?></span><?php endif; ?>
              </td>
              <td><?= $fmt($site['dive_type']) ?></td>
              <td class="readout"><?= $fmt($site['max_depth_m'], ' m') ?></td>
              <td><?= $fmt($site['min_certification']) ?></td>
              <td style="max-width:220px;white-space:normal;"><?= $fmt($site['signature_species']) ?></td>
              <td>
                <?php $hasHistory = !empty($site['site_history']) || !empty($site['wreck_background']) || !empty($site['vessel_name']); ?>
                <?php if ($hasHistory): ?>
                  <details>
                    <summary class="muted" style="cursor:pointer;">View</summary>
                    <div style="max-width:280px;white-space:normal;font-size:0.85rem;">
                      <?php if (!empty($site['vessel_name'])): ?><p><strong><?= e($site['vessel_name']) ?></strong><?= !empty($site['year_sunk']) ? ' — sunk ' . e((string) $site['year_sunk']) : '' ?><?= !empty($site['sinking_reason']) ? ' (' . e($site['sinking_reason']) . ')' : '' ?></p><?php endif; ?>
                      <?php if (!empty($site['site_history'])): ?><p><?= nl2br(e($site['site_history'])) ?></p><?php endif; ?>
                      <?php if (!empty($site['wreck_background'])): ?><p><?= nl2br(e($site['wreck_background'])) ?></p><?php endif; ?>
                      <?php if (!empty($site['conservation_status'])): ?><p><strong>Conservation:</strong> <?= e($site['conservation_status']) ?><?= $site['marine_protected_area'] ? ' (MPA)' : '' ?></p><?php endif; ?>
                    </div>
                  </details>
                <?php else: ?>—<?php endif; ?>
              </td>
              <td>
                <?php if (!$site['is_selected']): ?>
                <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/sites/' . $site['id'] . '/select')) ?>" style="margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-sm btn-secondary">Select</button>
                </form>
                <?php endif; ?>
              </td>
              <td>
                <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/sites/' . $site['id'] . '/delete')) ?>" style="margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-sm btn-secondary">Delete</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php else: ?>
      <p class="muted">No candidate dive sites researched yet.</p>
    <?php endif; ?>
    <h3>Add a candidate site</h3>
    <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/sites')) ?>">
      <?= csrf_field() ?>
      <div class="row">
        <div class="form-group" style="flex:1;"><label>Name *</label><input type="text" name="name" required></div>
        <div class="form-group"><label>Dive type</label><input type="text" name="dive_type" placeholder="Reef, Wreck, Wall, Drift..."></div>
        <div class="form-group"><label>Max depth (m)</label><input type="text" name="max_depth_m" style="width:80px;"></div>
        <div class="form-group"><label>Avg depth (m)</label><input type="text" name="avg_depth_m" style="width:80px;"></div>
      </div>
      <div class="row">
        <div class="form-group"><label>Water temp (°C)</label><input type="text" name="water_temp_c" style="width:80px;"></div>
        <div class="form-group"><label>Visibility (m)</label><input type="text" name="visibility_m" style="width:80px;"></div>
        <div class="form-group"><label>Current</label><input type="text" name="current_strength"></div>
        <div class="form-group"><label>Best season</label><input type="text" name="best_season"></div>
      </div>
      <div class="row">
        <div class="form-group"><label>Min. certification</label><input type="text" name="min_certification"></div>
        <div class="form-group"><label>Min. logged dives</label><input type="text" name="min_logged_dives" style="width:80px;"></div>
        <div class="form-group" style="flex:1;"><label>Special training required</label><input type="text" name="special_training_required"></div>
      </div>
      <div class="form-group"><label>Signature species</label><input type="text" name="signature_species" placeholder="What you're most likely to see"></div>
      <div class="form-group"><label>Rare / bucket-list species possible here</label><input type="text" name="rare_species"></div>
      <div class="form-group"><label>Your personal target species at this site</label><input type="text" name="personal_target_species"></div>
      <h3>Dive site history (optional — wrecks, conservation)</h3>
      <div class="row">
        <div class="form-group"><label>Vessel name</label><input type="text" name="vessel_name"></div>
        <div class="form-group"><label>Year built</label><input type="text" name="year_built" style="width:80px;"></div>
        <div class="form-group"><label>Year sunk</label><input type="text" name="year_sunk" style="width:80px;"></div>
        <div class="form-group" style="flex:1;"><label>Sinking reason</label><input type="text" name="sinking_reason"></div>
      </div>
      <div class="form-group"><label>Background / discovery story</label><textarea name="site_history" rows="2"></textarea></div>
      <div class="row">
        <div class="form-group"><label>Conservation status</label><input type="text" name="conservation_status"></div>
        <div class="form-group"><label style="font-weight:400;align-self:center;"><input type="checkbox" name="marine_protected_area" value="1"> Marine protected area</label></div>
      </div>
      <button type="submit" class="btn btn-primary btn-sm">Add site</button>
    </form>
  </div>

  <div class="card" id="accommodation">
    <h2 class="mt-0">Accommodation options</h2>
    <?php if (!empty($accommodationOptions)): ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Name</th><th>Type</th><th>Price</th><th>Dive package</th><th>Distance to sites</th><th>Pros</th><th>Cons</th><th></th><th></th></tr></thead>
        <tbody>
          <?php foreach ($accommodationOptions as $opt): ?>
            <tr<?= $opt['is_selected'] ? ' style="font-weight:600;"' : '' ?>>
              <td><?= e($opt['name']) ?><?= $opt['is_selected'] ? ' <span class="badge badge-active">Selected</span>' : '' ?></td>
              <td><?= e($opt['type']) ?></td>
              <td class="readout"><?= $opt['price'] !== null ? $money((float) $opt['price']) : '—' ?></td>
              <td><?= $opt['dive_package_included'] ? 'Yes' : '—' ?></td>
              <td><?= $fmt($opt['distance_to_dive_sites']) ?></td>
              <td style="max-width:180px;white-space:normal;"><?= $fmt($opt['pros']) ?></td>
              <td style="max-width:180px;white-space:normal;"><?= $fmt($opt['cons']) ?></td>
              <td>
                <?php if (!$opt['is_selected']): ?>
                <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/accommodation/' . $opt['id'] . '/select')) ?>" style="margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-sm btn-secondary">Select</button>
                </form>
                <?php endif; ?>
              </td>
              <td>
                <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/accommodation/' . $opt['id'] . '/delete')) ?>" style="margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-sm btn-secondary">Delete</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php else: ?>
      <p class="muted">No accommodation options compared yet.</p>
    <?php endif; ?>
    <h3>Add an option</h3>
    <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/accommodation')) ?>">
      <?= csrf_field() ?>
      <div class="row">
        <div class="form-group" style="flex:1;"><label>Name *</label><input type="text" name="name" required></div>
        <div class="form-group">
          <label>Type</label>
          <select name="type"><?php foreach ($accommodationTypes as $t): ?><option value="<?= e($t) ?>"><?= e($t) ?></option><?php endforeach; ?></select>
        </div>
        <div class="form-group"><label>Price</label><input type="text" name="price"></div>
        <div class="form-group"><label>Distance to dive sites</label><input type="text" name="distance_to_dive_sites"></div>
      </div>
      <div class="row">
        <div class="form-group"><label style="font-weight:400;"><input type="checkbox" name="dive_package_included" value="1"> Dive package included</label></div>
        <div class="form-group"><label style="font-weight:400;"><input type="checkbox" name="kitchen_available" value="1"> Kitchen available</label></div>
        <div class="form-group"><label style="font-weight:400;"><input type="checkbox" name="breakfast_included" value="1"> Breakfast included</label></div>
      </div>
      <div class="row">
        <div class="form-group" style="flex:1;"><label>Pros</label><textarea name="pros" rows="2"></textarea></div>
        <div class="form-group" style="flex:1;"><label>Cons</label><textarea name="cons" rows="2"></textarea></div>
      </div>
      <button type="submit" class="btn btn-primary btn-sm">Add option</button>
    </form>
  </div>

  <div class="card" id="gear">
    <h2 class="mt-0">Gear requirements</h2>
    <?php if (!empty($gearItems)): ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Item</th><th>Status</th><th>Linked equipment</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($gearItems as $item): ?>
            <tr>
              <td><?= e($item['item_name']) ?></td>
              <td>
                <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/gear/' . $item['id'] . '/status')) ?>" style="margin:0;">
                  <?= csrf_field() ?>
                  <select name="status" onchange="this.form.submit()">
                    <?php foreach ($gearStatuses as $s): ?><option value="<?= e($s) ?>" <?= $item['status'] === $s ? 'selected' : '' ?>><?= e($gearStatusLabels[$s]) ?></option><?php endforeach; ?>
                  </select>
                </form>
              </td>
              <td><?= !empty($item['manufacturer']) || !empty($item['model']) ? e(trim(($item['manufacturer'] ?? '') . ' ' . ($item['model'] ?? ''))) : '—' ?></td>
              <td>
                <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/gear/' . $item['id'] . '/delete')) ?>" style="margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-sm btn-secondary">Delete</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php else: ?>
      <p class="muted">No gear checklist items yet.</p>
    <?php endif; ?>
    <h3>Add a gear item</h3>
    <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/gear')) ?>" class="row">
      <?= csrf_field() ?>
      <div class="form-group" style="flex:1;"><label>Item</label><input type="text" name="item_name" placeholder="e.g. 5mm wetsuit, dive computer"></div>
      <div class="form-group">
        <label>Status</label>
        <select name="status"><?php foreach ($gearStatuses as $s): ?><option value="<?= e($s) ?>"><?= e($gearStatusLabels[$s]) ?></option><?php endforeach; ?></select>
      </div>
      <?php if (!empty($ownedEquipment)): ?>
      <div class="form-group">
        <label>Link to owned equipment (optional)</label>
        <select name="linked_equipment_id">
          <option value="">—</option>
          <?php foreach ($ownedEquipment as $eq): ?><option value="<?= (int) $eq['id'] ?>"><?= e(trim(($eq['manufacturer'] ?? '') . ' ' . ($eq['model'] ?? '') . ' (' . $eq['equipment_type'] . ')')) ?></option><?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>
      <div class="form-group" style="align-self:flex-end;"><button type="submit" class="btn btn-primary btn-sm">Add</button></div>
    </form>
  </div>

  <div class="card" id="budget">
    <h2 class="mt-0">Budget &amp; savings plan</h2>
    <?php if (!empty($_GET['budget_error'])): ?>
      <div class="alert alert-error"><?= e($_GET['budget_error']) ?></div>
    <?php endif; ?>
    <div class="table-scroll">
    <table>
      <thead><tr><th>Category</th><th>Planned</th><th>Actual</th><th>Difference</th><th>Set planned</th></tr></thead>
      <tbody>
        <?php foreach ($budgetSummary['rows'] as $row): ?>
          <tr>
            <td><?= e($row['category']) ?></td>
            <td class="readout"><?= $money($row['planned']) ?></td>
            <td class="readout"><?= $money($row['actual']) ?></td>
            <td class="readout" style="<?= $row['difference'] > 0 ? 'color:var(--color-danger);' : '' ?>"><?= $money($row['difference']) ?></td>
            <td>
              <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/budget')) ?>" class="row" style="margin:0;gap:4px;">
                <?= csrf_field() ?>
                <input type="hidden" name="category" value="<?= e($row['category']) ?>">
                <input type="text" name="planned_amount" value="<?= $row['planned'] > 0 ? e((string) $row['planned']) : '' ?>" style="width:90px;">
                <button type="submit" class="btn btn-sm btn-secondary">Save</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr style="font-weight:600;">
          <td>Total</td>
          <td class="readout"><?= $money($budgetSummary['total_planned']) ?></td>
          <td class="readout"><?= $money($budgetSummary['total_actual']) ?></td>
          <td class="readout" style="<?= $budgetSummary['total_difference'] > 0 ? 'color:var(--color-danger);' : '' ?>"><?= $money($budgetSummary['total_difference']) ?></td>
          <td></td>
        </tr>
      </tfoot>
    </table>
    </div>

    <h3>Savings plan</h3>
    <div class="stat-row">
      <div class="stat-tile"><div class="value readout"><?= $money($savingsPlan['total_cost']) ?></div><div class="label">Total trip cost</div></div>
      <div class="stat-tile"><div class="value readout"><?= $money($savingsPlan['current_savings']) ?></div><div class="label">Saved so far</div></div>
      <div class="stat-tile"><div class="value readout"><?= $money($savingsPlan['remaining']) ?></div><div class="label">Remaining</div></div>
      <div class="stat-tile"><div class="value readout"><?= $savingsPlan['percent_funded'] ?>%</div><div class="label">Funded</div></div>
      <?php if ($savingsPlan['monthly_savings_needed'] !== null): ?>
        <div class="stat-tile"><div class="value readout"><?= $money($savingsPlan['monthly_savings_needed']) ?></div><div class="label">Needed / month</div></div>
      <?php endif; ?>
    </div>
    <div class="row" style="gap:var(--space-2);margin-top:var(--space-2);">
      <?php foreach ($savingsPlan['milestones'] as $m): ?>
        <span class="badge badge-<?= $m['reached'] ? 'active' : 'planned' ?>"><?= $m['reached'] ? '✓' : '' ?> <?= (int) $m['percent'] ?>% funded</span>
      <?php endforeach; ?>
    </div>
    <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/savings')) ?>" style="margin-top:var(--space-3);">
      <?= csrf_field() ?>
      <div class="row" style="align-items:flex-end;">
        <div class="form-group"><label for="current_savings_inline">Update current savings</label><input type="text" id="current_savings_inline" name="current_savings" value="<?= $fmt($trip['current_savings']) === '—' ? '' : e((string) $trip['current_savings']) ?>" style="width:120px;"></div>
        <div class="form-group"><button type="submit" class="btn btn-sm btn-secondary">Save</button></div>
      </div>
    </form>
  </div>

  <div class="card">
    <h2 class="mt-0">Trip details</h2>
    <div class="table-scroll">
      <table>
      <tr><th>Destination</th><td><?= $fmt($trip['destination']) ?></td><th>Country / region</th><td><?= $fmt(trim(($trip['country'] ?? '') . (!empty($trip['region']) ? ', ' . $trip['region'] : ''))) ?></td></tr>
      <tr><th>Start date</th><td><?= $fmt($trip['start_date']) ?></td><th>End date</th><td><?= $fmt($trip['end_date']) ?></td></tr>
      <tr><th>Dive operator</th><td><?= $fmt($trip['dive_operator']) ?></td><th>Travel companions</th><td><?= $fmt($trip['travel_companions']) ?></td></tr>
    </table>
      </div>
    <?php foreach ([
        'trip_reason' => 'Why this trip', 'dream_dive' => 'The dream dive', 'primary_quest' => 'Primary quest',
        'accommodation' => 'Accommodation', 'transport' => 'Transport', 'bookings' => 'Bookings', 'contacts' => 'Contacts', 'notes' => 'Notes',
    ] as $field => $label): ?>
      <?php if (!empty($trip[$field])): ?>
        <p style="margin-top:var(--space-3);"><strong><?= e($label) ?>:</strong><br><span style="white-space:pre-wrap;"><?= e($trip[$field]) ?></span></p>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>

  <?php
  $hasLogistics = array_filter([$trip['departure_airport'], $trip['arrival_airport'], $trip['airline'], $trip['flight_cost'], $trip['luggage_allowance'], $trip['dive_gear_allowance'], $trip['ground_transport_notes'], $trip['rental_vehicle_notes'], $trip['local_logistics_notes'], $trip['food_notes']]);
  ?>
  <?php if (!empty($hasLogistics)): ?>
  <div class="card">
    <h2 class="mt-0">Travel &amp; logistics</h2>
    <div class="table-scroll">
      <table>
      <tr><th>Departure airport</th><td><?= $fmt($trip['departure_airport']) ?></td><th>Arrival airport</th><td><?= $fmt($trip['arrival_airport']) ?></td></tr>
      <tr><th>Airline</th><td><?= $fmt($trip['airline']) ?></td><th>Flight cost</th><td class="readout"><?= $trip['flight_cost'] !== null ? $money((float) $trip['flight_cost']) : '—' ?></td></tr>
      <tr><th>Luggage allowance</th><td><?= $fmt($trip['luggage_allowance']) ?></td><th>Dive gear allowance</th><td><?= $fmt($trip['dive_gear_allowance']) ?></td></tr>
    </table>
    </div>
    <?php foreach (['ground_transport_notes' => 'Ground transport', 'rental_vehicle_notes' => 'Rental vehicle', 'local_logistics_notes' => 'Local logistics', 'food_notes' => 'Food planning'] as $field => $label): ?>
      <?php if (!empty($trip[$field])): ?>
        <p style="margin-top:var(--space-3);"><strong><?= e($label) ?>:</strong><br><span style="white-space:pre-wrap;"><?= e($trip[$field]) ?></span></p>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php
  $hasDivingReq = array_filter([$trip['required_certification'], $trip['required_specialties'], $trip['min_logged_dives_required'], $trip['recommended_logged_dives'], $trip['recent_diving_requirement'], $trip['experience_gaps']]);
  ?>
  <?php if (!empty($hasDivingReq)): ?>
  <div class="card">
    <h2 class="mt-0">Diving requirements</h2>
    <div class="table-scroll">
      <table>
      <tr><th>Min. certification</th><td><?= $fmt($trip['required_certification']) ?></td><th>Specialties</th><td><?= $fmt($trip['required_specialties']) ?></td></tr>
      <tr><th>Min. logged dives</th><td class="readout"><?= $fmt($trip['min_logged_dives_required']) ?></td><th>Recommended dives</th><td class="readout"><?= $fmt($trip['recommended_logged_dives']) ?></td></tr>
      <tr><th>Recent-diving requirement</th><td colspan="3"><?= $fmt($trip['recent_diving_requirement']) ?></td></tr>
    </table>
    </div>
    <?php if (!empty($trip['experience_gaps'])): ?>
      <p style="margin-top:var(--space-3);"><strong>Experience gaps / training needed:</strong><br><span style="white-space:pre-wrap;"><?= e($trip['experience_gaps']) ?></span></p>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php
  $hasSafety = array_filter([$trip['dan_membership_active'], $trip['dan_coverage_type'], $trip['travel_insurance_provider'], $trip['insurance_policy_number'], $trip['emergency_fund_amount'], $trip['backup_payment_method']]);
  ?>
  <?php if (!empty($hasSafety)): ?>
  <div class="card">
    <h2 class="mt-0">Safety &amp; insurance</h2>
    <div class="table-scroll">
      <table>
      <tr><th>DAN membership</th><td><?= $trip['dan_membership_active'] ? 'Active' : '—' ?></td><th>Coverage type</th><td><?= $fmt($trip['dan_coverage_type']) ?></td></tr>
      <tr><th>DAN coverage expiry</th><td><?= $fmt($trip['dan_coverage_expiry']) ?></td><th>Insurance provider</th><td><?= $fmt($trip['travel_insurance_provider']) ?></td></tr>
      <tr><th>Policy number</th><td><?= $fmt($trip['insurance_policy_number']) ?></td><th>Coverage dates</th><td><?= $fmt($trip['insurance_coverage_dates']) ?></td></tr>
      <tr><th>Emergency fund</th><td class="readout"><?= $trip['emergency_fund_amount'] !== null ? $money((float) $trip['emergency_fund_amount']) : '—' ?></td><th>Backup payment method</th><td><?= $fmt($trip['backup_payment_method']) ?></td></tr>
    </table>
    </div>
    <div class="row" style="gap:var(--space-2);margin-top:var(--space-2);">
      <?php foreach (['insurance_medical_coverage' => 'Medical', 'insurance_dive_coverage' => 'Dive', 'insurance_equipment_coverage' => 'Equipment', 'insurance_cancellation_coverage' => 'Cancellation'] as $field => $label): ?>
        <?php if ($trip[$field]): ?><span class="badge badge-active"><?= e($label) ?> coverage</span><?php endif; ?>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <?php
  $hasDocs = array_filter([$trip['passport_expiry'], $trip['visa_required'], $trip['visa_type'], $trip['visa_status'], $trip['visa_deadline']], static fn ($v) => $v !== null && $v !== '');
  ?>
  <?php if (!empty($hasDocs) || $trip['passport_valid'] !== null): ?>
  <div class="card">
    <h2 class="mt-0">Travel documentation</h2>
    <div class="table-scroll">
      <table>
      <tr><th>Passport valid</th><td><?= $trip['passport_valid'] ? 'Yes' : ($trip['passport_valid'] === null ? '—' : 'No') ?></td><th>Passport expiry</th><td><?= $fmt($trip['passport_expiry']) ?></td></tr>
      <tr><th>Copies stored</th><td><?= $trip['passport_copies_stored'] ? 'Yes' : '—' ?></td><th>Visa required</th><td><?= $trip['visa_required'] ? 'Yes' : ($trip['visa_required'] === null ? '—' : 'No') ?></td></tr>
      <tr><th>Visa type</th><td><?= $fmt($trip['visa_type']) ?></td><th>Visa status</th><td><?= $fmt($trip['visa_status']) ?></td></tr>
      <tr><th>Visa deadline</th><td colspan="3"><?= $fmt($trip['visa_deadline']) ?></td></tr>
    </table>
    </div>
  </div>
  <?php endif; ?>

  <?php
  $hasDebrief = array_filter([$trip['best_dive_notes'], $trip['worst_challenge_notes'], $trip['lessons_learned']]);
  ?>
  <?php if (!empty($hasDebrief) || $trip['status'] === 'Completed'): ?>
  <div class="card">
    <h2 class="mt-0">Trip outcome &amp; debrief</h2>
    <div class="stat-row">
      <div class="stat-tile"><div class="value"><?= (int) $summary['dive_count'] ?></div><div class="label">Dives completed</div></div>
      <div class="stat-tile"><div class="value"><?= (int) $summary['sites_visited'] ?></div><div class="label">Sites visited</div></div>
      <div class="stat-tile"><div class="value"><?= (int) $summary['species_encountered'] ?></div><div class="label">Species seen</div></div>
      <div class="stat-tile"><div class="value"><?= (int) $planningProgress['done'] ?> / <?= (int) $planningProgress['total'] ?></div><div class="label">Goals/checklist done</div></div>
      <div class="stat-tile"><div class="value readout" style="<?= $budgetSummary['total_difference'] > 0 ? 'color:var(--color-danger);' : '' ?>"><?= $money($budgetSummary['total_difference']) ?></div><div class="label">Budget vs. actual</div></div>
    </div>
    <?php if ($trip['final_rating'] !== null || $trip['would_return'] !== null): ?>
      <p style="margin-top:var(--space-3);">
        <?php if ($trip['final_rating'] !== null): ?><strong>Final rating:</strong> <?= str_repeat('★', (int) $trip['final_rating']) . str_repeat('☆', 5 - (int) $trip['final_rating']) ?><?php endif; ?>
        <?php if ($trip['would_return'] !== null): ?> <?= $trip['final_rating'] !== null ? '· ' : '' ?><?= $trip['would_return'] ? 'Would return' : 'Would not return' ?><?php endif; ?>
      </p>
    <?php endif; ?>
    <?php foreach (['best_dive_notes' => 'Best dive', 'worst_challenge_notes' => 'Biggest challenge', 'lessons_learned' => 'Lessons learned'] as $field => $label): ?>
      <?php if (!empty($trip[$field])): ?>
        <p style="margin-top:var(--space-3);"><strong><?= e($label) ?>:</strong><br><span style="white-space:pre-wrap;"><?= e($trip[$field]) ?></span></p>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php
  $conditionsHeading = 'Conditions' . ($conditionsSite !== null ? ' — ' . $conditionsSite['name'] . ' (' . $trip['start_date'] . ')' : '');
  ?>
  <?= View::render('conditions/_card', [
      'conditions' => $conditions,
      'weatherEnabled' => $weatherEnabled,
      'tidesEnabled' => $tidesEnabled,
      'heading' => $conditionsHeading,
  ], null) ?>
  <?php if (($weatherEnabled || $tidesEnabled) && $conditionsSite === null): ?>
    <p class="muted" style="margin-top:calc(-1 * var(--space-3));">Link a dive to a site with GPS coordinates to see conditions for this trip.</p>
  <?php endif; ?>

  <div class="card">
    <h2 class="mt-0">Costs (total: <?= $money($summary['total_cost']) ?>)</h2>
    <?php if (!empty($_GET['cost_error'])): ?>
      <div class="alert alert-error"><?= e($_GET['cost_error']) ?></div>
    <?php endif; ?>
    <?php if (!empty($costs)): ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Category</th><th>Description</th><th>Date</th><th>Amount</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($costs as $cost): ?>
            <tr>
              <td><?= e($cost['category']) ?></td>
              <td><?= $fmt($cost['description']) ?></td>
              <td><?= $fmt($cost['cost_date']) ?></td>
              <td><?= $money((float) $cost['amount']) ?></td>
              <td>
                <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/costs/' . $cost['id'] . '/delete')) ?>" style="margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-sm btn-secondary">Delete</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>
    <h3>Add a cost</h3>
    <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/costs')) ?>">
      <?= csrf_field() ?>
      <div class="row">
        <div class="form-group">
          <label for="category">Category</label>
          <select id="category" name="category">
            <?php foreach ($costCategories as $opt): ?><option value="<?= e($opt) ?>"><?= e($opt) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="description">Description</label>
          <input type="text" id="description" name="description">
        </div>
        <div class="form-group">
          <label for="amount">Amount *</label>
          <input type="text" id="amount" name="amount" required>
        </div>
        <div class="form-group">
          <label for="cost_date">Date</label>
          <input type="date" id="cost_date" name="cost_date">
        </div>
      </div>
      <button type="submit" class="btn btn-primary btn-sm">Add cost</button>
    </form>
  </div>

  <div class="card">
    <h2 class="mt-0">Packing list</h2>
    <?php if (!empty($packingItems)): ?>
      <ul style="list-style:none;padding:0;">
        <?php foreach ($packingItems as $item): ?>
          <li class="row" style="align-items:center;justify-content:space-between;padding:4px 0;">
            <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/packing/' . $item['id'] . '/toggle')) ?>" style="margin:0;">
              <?= csrf_field() ?>
              <label style="font-weight:400;cursor:pointer;">
                <input type="checkbox" onchange="this.form.submit()" <?= $item['is_packed'] ? 'checked' : '' ?>>
                <span style="<?= $item['is_packed'] ? 'text-decoration:line-through;color:var(--color-text-muted);' : '' ?>"><?= e($item['item_name']) ?></span>
              </label>
            </form>
            <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/packing/' . $item['id'] . '/delete')) ?>" style="margin:0;">
              <?= csrf_field() ?>
              <button type="submit" class="btn btn-sm btn-secondary">Remove</button>
            </form>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <p class="muted">No packing items yet.</p>
    <?php endif; ?>
    <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/packing')) ?>" class="row">
      <?= csrf_field() ?>
      <input type="text" name="item_name" placeholder="Add an item...">
      <button type="submit" class="btn btn-primary btn-sm">Add</button>
    </form>
  </div>

  <div class="card">
    <h2 class="mt-0">Documents &amp; photos</h2>
    <?php $redirectTo = 'trips/' . $trip['id']; ?>
    <?= View::render('media/_upload_form', ['redirectTo' => $redirectTo, 'entityType' => 'trip', 'entityId' => $trip['id']], null) ?>
    <?= View::render('media/_grid', ['items' => $media, 'redirectTo' => $redirectTo], null) ?>
  </div>

  <div class="card">
    <h2 class="mt-0">Dives on this trip (<?= count($dives) ?>)</h2>
    <?php if (empty($dives)): ?>
      <p class="muted">No dives linked yet — link one from a dive's create/edit form.</p>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>#</th><th>Date</th><th>Site</th><th>Duration</th></tr></thead>
        <tbody>
          <?php foreach ($dives as $d): ?>
            <tr>
              <td><?= module_link('dive.logging', 'dives/' . $d['id'], (string) ($d['dive_number'] ?? $d['id'])) ?></td>
              <td><?= e($d['dive_date']) ?></td>
              <td><?= e($d['dive_site_name']) ?></td>
              <td><?= $fmt($d['duration_minutes'], ' min') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>
  </div>

  <a href="<?= e(app_url('trips')) ?>" class="btn btn-secondary">&larr; Back to Trips</a>
</div>
