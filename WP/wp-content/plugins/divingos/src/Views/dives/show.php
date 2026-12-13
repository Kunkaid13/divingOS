<?php
use DivingOS\Core\Http\View;

$fmt = static fn ($value, string $suffix = '') => $value === null || $value === '' ? '—' : e((string) $value) . $suffix;
// A measured/computed figure gets the dive-computer "readout" treatment (see base.css .readout) — never free text.
$reading = static fn ($value, string $suffix = '') => $value === null || $value === '' ? '—' : '<span class="readout">' . e((string) $value) . $suffix . '</span>';
?>
<div class="stack">
  <div class="row" style="justify-content:space-between;align-items:center;">
    <div>
      <h1 class="mt-0">
        Dive <?= $dive['dive_number'] !== null ? '#' . e((string) $dive['dive_number']) : '' ?> —
        <?php if (!empty($dive['dive_site_id'])): ?>
          <?= module_link('dive.sites', 'dive-sites/' . $dive['dive_site_id'], (string) $dive['dive_site_name']) ?>
        <?php else: ?>
          <?= e($dive['dive_site_name']) ?>
        <?php endif; ?>
      </h1>
      <?php if ($trip && module_on('trip.planning')): ?>
        <p class="muted" style="margin:0;">Part of <a href="<?= e(app_url('trips/' . $trip['id'])) ?>"><?= e($trip['name']) ?></a></p>
      <?php endif; ?>
    </div>
    <div class="row">
      <a href="<?= e(app_url('dives/' . $dive['id'] . '/edit')) ?>" class="btn btn-secondary">Edit</a>
      <form method="post" action="<?= e(app_url('dives/' . $dive['id'] . '/delete')) ?>" onsubmit="return confirm('Delete this dive? This cannot be undone.');" style="margin:0;">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-secondary" style="color:var(--color-danger);">Delete</button>
      </form>
    </div>
  </div>

  <?php if (!empty($_GET['shared'])): ?>
    <div class="alert alert-success">Shared to your feed.</div>
  <?php endif; ?>
  <?php if (!empty($_GET['share_error'])): ?>
    <div class="alert alert-error"><?= e($_GET['share_error']) ?></div>
  <?php endif; ?>

<?php if (module_on('social.feed')): ?>
  <details class="card">
    <summary style="cursor:pointer;font-weight:600;">📣 Share this dive to your feed</summary>
    <form method="post" action="<?= e(app_url('feed/share')) ?>" style="margin-top: var(--space-2);">
      <?= csrf_field() ?>
      <input type="hidden" name="post_type" value="dive">
      <input type="hidden" name="entity_id" value="<?= (int) $dive['id'] ?>">
      <input type="hidden" name="redirect_to" value="<?= e(app_url('dives/' . $dive['id'])) ?>">
      <p class="muted" style="margin-top:0;">Shares the site, date, depth/duration, conditions, species seen and buddy — nothing else.</p>
      <div class="form-group">
        <label for="caption">Add a caption (optional)</label>
        <input type="text" id="caption" name="caption" placeholder="What made this dive great?">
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
    <h2 class="mt-0">Basic information</h2>
    <div class="table-scroll">
      <table>
      <tr><th>Date</th><td><?= $fmt($dive['dive_date']) ?></td><th>Time</th><td><?= $fmt($dive['start_time']) ?> &ndash; <?= $fmt($dive['end_time']) ?></td></tr>
      <tr><th>Duration</th><td><?= $reading($dive['duration_minutes'], ' min') ?></td><th>Access</th><td><?= $fmt(ucfirst($dive['access_type'] ?? '')) ?></td></tr>
      <tr><th>Entry method</th><td><?= $fmt($dive['entry_method']) ?></td><th>Dive type</th><td><?= $fmt($dive['dive_type']) ?></td></tr>
      <tr><th>Buddy</th><td><?= $fmt($dive['buddy']) ?></td><th>Dive master</th><td><?= $fmt($dive['dive_master']) ?></td></tr>
      <tr><th>Water body</th><td colspan="3"><?= $fmt($waterBodyType) ?></td></tr>
      <?php if ($dive['moon']): ?>
        <tr><th>Moon phase</th><td colspan="3"><?= e($dive['moon']['phase']) ?> (<?= (int) $dive['moon']['illumination_percent'] ?>% illuminated)</td></tr>
      <?php endif; ?>
    </table>
      </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Conditions</h2>
    <div class="table-scroll">
      <table>
      <tr><th>Max depth</th><td><?= $reading($dive['max_depth_display'], ' ' . $dive['depth_label']) ?></td><th>Avg depth</th><td><?= $reading($dive['avg_depth_display'], ' ' . $dive['depth_label']) ?></td></tr>
      <tr><th>Water temp</th><td><?= $reading($dive['water_temp_display'], ' ' . $dive['temp_label']) ?></td><th>Air temp</th><td><?= $reading($dive['air_temp_display'], ' ' . $dive['temp_label']) ?></td></tr>
      <tr><th>Visibility</th><td><?= $reading($dive['visibility_display'], ' ' . $dive['depth_label']) ?></td><th>Current</th><td><?= $fmt($dive['current']) ?></td></tr>
      <tr><th>Swell</th><td><?= $fmt($dive['swell']) ?></td><th>Tide</th><td><?= $fmt($dive['tide']) ?></td></tr>
      <tr><th>Surface</th><td><?= $fmt($dive['surface_conditions']) ?></td><th>Weather</th><td><?= $fmt($dive['weather']) ?></td></tr>
    </table>
      </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Gas &amp; cylinder</h2>
    <div class="table-scroll">
      <table>
      <tr><th>Gas</th><td><?= $fmt($dive['gas_type']) ?></td><th>Nitrox %</th><td><?= $reading($dive['nitrox_percentage'], '%') ?></td></tr>
      <tr><th>Cylinder</th><td><?= $dive['cylinder_size'] !== null ? $reading($dive['cylinder_size'], ' ' . ($dive['cylinder_unit'] === 'cuft' ? 'cu ft' : 'L')) : '—' ?></td><th>PPO2</th><td><?= $reading($dive['ppo2']) ?></td></tr>
      <tr><th>Start pressure</th><td><?= $reading($dive['start_pressure_display'], ' ' . $dive['pressure_label']) ?></td><th>End pressure</th><td><?= $reading($dive['end_pressure_display'], ' ' . $dive['pressure_label']) ?></td></tr>
      <tr><th>SAC/RMV</th><td colspan="3"><?= $dive['sac_lpm'] !== null ? '<span class="readout" style="font-size:1.05em;">' . e((string) $dive['sac_lpm']) . ' L/min</span>' : '<span class="muted">Not enough data to calculate</span>' ?></td></tr>
    </table>
      </div>
  </div>

  <?php if (!empty($dive['notes'])): ?>
    <div class="card">
      <h2 class="mt-0">Notes</h2>
      <p style="white-space:pre-wrap;"><?= e($dive['notes']) ?></p>
    </div>
  <?php endif; ?>

  <?php if (!empty($equipmentUsed) && module_on('equipment.inventory')): ?>
    <div class="card">
      <h2 class="mt-0">Equipment used</h2>
      <ul>
        <?php foreach ($equipmentUsed as $eq): ?>
          <li><a href="<?= e(app_url('equipment/' . $eq['id'])) ?>"><?= e(trim(($eq['manufacturer'] ?? '') . ' ' . ($eq['model'] ?? '') . ' — ' . $eq['equipment_type'])) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <?php if (!empty($speciesSeen) && module_on('species.tracking')): ?>
    <div class="card">
      <h2 class="mt-0">Species seen</h2>
      <ul>
        <?php foreach ($speciesSeen as $sp): ?>
          <li><a href="<?= e(app_url('species/' . $sp['id'])) ?>"><?= e($sp['common_name']) ?></a><?= $sp['scientific_name'] ? ' <em class="muted">(' . e($sp['scientific_name']) . ')</em>' : '' ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <?php if (module_on('journal')): ?>
  <div class="card">
    <div class="row" style="justify-content:space-between;align-items:center;">
      <h2 class="mt-0">Journal entries</h2>
      <a href="<?= e(app_url('journal/create?dive_id=' . $dive['id'])) ?>" class="btn btn-sm btn-secondary">Write one</a>
    </div>
    <?php if (empty($journalEntries)): ?>
      <p class="muted">No journal entries about this dive yet.</p>
    <?php else: ?>
      <ul>
        <?php foreach ($journalEntries as $entry): ?>
          <li><a href="<?= e(app_url('journal/' . $entry['id'])) ?>"><?= e($entry['title']) ?></a> <span class="badge badge-<?= $entry['visibility'] === 'private' ? 'planned' : 'active' ?>"><?= e(ucfirst($entry['visibility'])) ?></span></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if (module_on('media.storage')): ?>
  <div class="card">
    <h2 class="mt-0">Photos &amp; videos</h2>
    <?php $redirectTo = 'dives/' . $dive['id']; ?>
    <?= View::render('media/_upload_form', ['redirectTo' => $redirectTo, 'entityType' => 'dive', 'entityId' => $dive['id']], null) ?>
    <?= View::render('media/_grid', ['items' => $media, 'redirectTo' => $redirectTo], null) ?>
  </div>
  <?php endif; ?>

  <div class="card">
    <h2 class="mt-0">Sign-off</h2>
    <?php if (!empty($_GET['signature_error'])): ?>
      <div class="alert alert-error"><?= e($_GET['signature_error']) ?></div>
    <?php endif; ?>
    <div class="row">
      <?php foreach (['buddy' => 'Buddy', 'dive_master' => 'Dive Master'] as $role => $roleLabel): ?>
        <div class="card" style="flex:1;min-width:280px;background:var(--color-surface-alt);">
          <h3 class="mt-0"><?= e($roleLabel) ?> sign-off</h3>
          <?php if (isset($signatures[$role])): ?>
            <?php $sig = $signatures[$role]; ?>
            <p style="margin-bottom:var(--space-2);"><strong><?= e($sig['signer_name']) ?></strong><br><span class="muted readout" style="font-size:0.85em;">Signed <?= e($sig['signed_at']) ?></span></p>
            <?php if ($sig['image_media_id']): ?>
              <img src="<?= e(app_url('media/' . $sig['image_media_id'] . '/file')) ?>" alt="<?= e($roleLabel) ?> signature" style="max-width:240px;width:100%;border:1px solid var(--color-border);border-radius:var(--radius-sm);background:#fff;display:block;">
            <?php endif; ?>
            <form method="post" action="<?= e(app_url('dives/' . $dive['id'] . '/signature/' . $role . '/delete')) ?>" onsubmit="return confirm('Remove this signature? They can sign again afterwards.');" style="margin-top:var(--space-2);">
              <?= csrf_field() ?>
              <button type="submit" class="btn btn-sm btn-secondary">Remove &amp; re-sign</button>
            </form>
          <?php else: ?>
            <form method="post" action="<?= e(app_url('dives/' . $dive['id'] . '/signature')) ?>" class="signature-pad">
              <?= csrf_field() ?>
              <input type="hidden" name="role" value="<?= e($role) ?>">
              <input type="hidden" class="signature-data" name="signature_data">
              <div class="row" style="gap:var(--space-3);margin-bottom:var(--space-2);">
                <label style="font-weight:400;display:flex;align-items:center;gap:4px;"><input type="radio" name="<?= e($role) ?>_mode" value="draw" data-signature-mode checked> Draw</label>
                <label style="font-weight:400;display:flex;align-items:center;gap:4px;"><input type="radio" name="<?= e($role) ?>_mode" value="type" data-signature-mode> Type</label>
              </div>
              <canvas class="signature-canvas" width="280" height="120" style="border:1px solid var(--color-border);border-radius:var(--radius-sm);background:#fff;touch-action:none;width:100%;max-width:280px;height:120px;display:block;"></canvas>
              <div class="form-group" style="margin-top:var(--space-2);">
                <label for="<?= e($role) ?>_signer_name">Name</label>
                <input type="text" id="<?= e($role) ?>_signer_name" class="signer-name" name="signer_name" required>
              </div>
              <button type="button" class="btn btn-sm btn-secondary signature-clear">Clear</button>
              <button type="submit" class="btn btn-sm btn-primary">Save signature</button>
            </form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <script src="<?= e(asset('js/signature-pad.js')) ?>"></script>

  <a href="<?= e(app_url('dives')) ?>" class="btn btn-secondary">&larr; Back to Dive Log</a>
</div>
