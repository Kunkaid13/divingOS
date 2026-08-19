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
      <a href="<?= e(app_url('trips/' . $trip['id'] . '/edit')) ?>" class="btn btn-secondary">Edit</a>
      <form method="post" action="<?= e(app_url('trips/' . $trip['id'] . '/delete')) ?>" onsubmit="return confirm('Delete this trip? Dives linked to it will keep their own records but lose the trip link.');" style="margin:0;">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-secondary" style="color:var(--color-danger);">Delete</button>
      </form>
    </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Summary</h2>
    <div class="row">
      <div class="stat-tile"><div class="value"><?= (int) $summary['dive_count'] ?></div><div class="label">Dives</div></div>
      <div class="stat-tile"><div class="value"><?= (int) $summary['bottom_time_minutes'] ?></div><div class="label">Bottom time (min)</div></div>
      <div class="stat-tile"><div class="value"><?= (int) $summary['sites_visited'] ?></div><div class="label">Sites visited</div></div>
      <div class="stat-tile"><div class="value"><?= $money($summary['total_cost']) ?></div><div class="label">Total cost</div></div>
      <div class="stat-tile"><div class="value"><?= (int) $summary['media_count'] ?></div><div class="label">Photos/videos</div></div>
      <div class="stat-tile"><div class="value">—</div><div class="label">Species (not tracked yet)</div></div>
    </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Trip details</h2>
    <table>
      <tr><th>Destination</th><td><?= $fmt($trip['destination']) ?></td><th>Dive operator</th><td><?= $fmt($trip['dive_operator']) ?></td></tr>
      <tr><th>Start date</th><td><?= $fmt($trip['start_date']) ?></td><th>End date</th><td><?= $fmt($trip['end_date']) ?></td></tr>
    </table>
    <?php foreach (['accommodation' => 'Accommodation', 'transport' => 'Transport', 'bookings' => 'Bookings', 'contacts' => 'Contacts', 'notes' => 'Notes'] as $field => $label): ?>
      <?php if (!empty($trip[$field])): ?>
        <p style="margin-top:var(--space-3);"><strong><?= e($label) ?>:</strong><br><span style="white-space:pre-wrap;"><?= e($trip[$field]) ?></span></p>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>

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
      <table>
        <thead><tr><th>#</th><th>Date</th><th>Site</th><th>Duration</th></tr></thead>
        <tbody>
          <?php foreach ($dives as $d): ?>
            <tr>
              <td><a href="<?= e(app_url('dives/' . $d['id'])) ?>"><?= e((string) ($d['dive_number'] ?? $d['id'])) ?></a></td>
              <td><?= e($d['dive_date']) ?></td>
              <td><?= e($d['dive_site_name']) ?></td>
              <td><?= $fmt($d['duration_minutes'], ' min') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

  <a href="<?= e(app_url('trips')) ?>" class="btn btn-secondary">&larr; Back to Trips</a>
</div>
