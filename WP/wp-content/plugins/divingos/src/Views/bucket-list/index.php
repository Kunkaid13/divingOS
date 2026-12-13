<?php
$statusLabels = ['not_started' => 'Not started', 'planned' => 'Planned', 'done' => 'Done'];
$statusBadges = ['not_started' => 'disabled', 'planned' => 'planned', 'done' => 'active'];
?>
<div class="stack">
  <div class="page-head">
    <div><h1><?= icon('star') ?> Bucket List</h1><p class="page-sub">Aspirational diving experiences — places, wrecks, skills, certifications you want to do someday. Mark them done when you get there.</p></div>
  </div>

  <?= \DivingOS\Core\Http\View::render('progress/_tabs', ['active' => 'bucket-list'], null) ?>

  <?php if (!empty($_GET['item_error'])): ?>
    <div class="alert alert-error"><?= e($_GET['item_error']) ?></div>
  <?php endif; ?>

  <div class="stat-row">
    <div class="stat-tile"><div class="value"><?= (int) $statusCounts['not_started'] ?></div><div class="label">Not started</div></div>
    <div class="stat-tile"><div class="value"><?= (int) $statusCounts['planned'] ?></div><div class="label">Planned</div></div>
    <div class="stat-tile"><div class="value"><?= (int) $statusCounts['done'] ?></div><div class="label">Done</div></div>
  </div>

  <div class="card">
    <?php if (empty($items)): ?>
      <p class="muted">Nothing on your list yet — try "Dive a wreck" below.</p>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Item</th><th>Category</th><th>Priority</th><th>Status</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($items as $item): ?>
            <tr>
              <td>
                <?= e($item['title']) ?>
                <?php if (!empty($item['location_text']) || !empty($item['linked_dive_site_name'])): ?>
                  <div class="muted" style="font-size:0.85em;"><?= e($item['linked_dive_site_name'] ?? $item['location_text']) ?></div>
                <?php endif; ?>
                <?php if ($item['status'] === 'done' && !empty($item['linked_dive_date'])): ?>
                  <div class="muted" style="font-size:0.85em;">Fulfilled on dive #<?= e((string) ($item['linked_dive_number'] ?? $item['linked_dive_id'])) ?> (<?= e($item['linked_dive_date']) ?>)</div>
                <?php endif; ?>
              </td>
              <td><?= e($item['category']) ?></td>
              <td><?= e($item['priority']) ?></td>
              <td><span class="badge badge-<?= e($statusBadges[$item['status']]) ?>"><?= e($statusLabels[$item['status']]) ?></span></td>
              <td>
                <a href="<?= e(app_url('bucket-list/' . $item['id'] . '/edit')) ?>" class="icon-btn" title="Edit" aria-label="Edit"><?= icon('edit') ?></a>
                <?php if ($item['status'] !== 'done'): ?>
                  <form method="post" action="<?= e(app_url('bucket-list/' . $item['id'] . '/done')) ?>" style="display:inline;margin:0;">
                    <?= csrf_field() ?>
                    <select name="linked_dive_id" style="width:auto;display:inline-block;">
                      <option value="">— No linked dive —</option>
                      <?php foreach ($dives as $d): ?>
                        <option value="<?= (int) $d['id'] ?>">#<?= e((string) ($d['dive_number'] ?? $d['id'])) ?> — <?= e($d['dive_date']) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-sm btn-secondary">Mark done</button>
                  </form>
                  <?php if ($item['status'] === 'not_started'): ?>
                    <form method="post" action="<?= e(app_url('bucket-list/' . $item['id'] . '/planned')) ?>" style="display:inline;margin:0;">
                      <?= csrf_field() ?>
                      <button type="submit" class="btn btn-sm btn-secondary">Mark planned</button>
                    </form>
                  <?php endif; ?>
                <?php else: ?>
                  <form method="post" action="<?= e(app_url('bucket-list/' . $item['id'] . '/reopen')) ?>" style="display:inline;margin:0;">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-secondary">Reopen</button>
                  </form>
                <?php endif; ?>
                <form method="post" action="<?= e(app_url('bucket-list/' . $item['id'] . '/delete')) ?>" style="display:inline;margin:0;">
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

    <h3>New item</h3>
    <form method="post" action="<?= e(app_url('bucket-list')) ?>">
      <?= csrf_field() ?>
      <div class="row">
        <div class="form-group" style="flex:1;">
          <label for="title">Title *</label>
          <input type="text" id="title" name="title" placeholder="e.g. Dive the SS Thistlegorm" required>
        </div>
        <div class="form-group">
          <label for="category">Category</label>
          <select id="category" name="category">
            <?php foreach ($categories as $c): ?><option value="<?= e($c) ?>"><?= e($c) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="priority">Priority</label>
          <select id="priority" name="priority">
            <?php foreach ($priorities as $p): ?><option value="<?= e($p) ?>"><?= e($p) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="linked_dive_site_id">Existing dive site (optional)</label>
          <select id="linked_dive_site_id" name="linked_dive_site_id">
            <option value="">— None —</option>
            <?php foreach ($diveSites as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="location_text">Or a place not in your sites yet</label>
          <input type="text" id="location_text" name="location_text" placeholder="e.g. Palau">
        </div>
        <div class="form-group">
          <label for="target_date">Target date</label>
          <input type="date" id="target_date" name="target_date">
        </div>
      </div>
      <div class="form-group">
        <label for="notes">Notes</label>
        <textarea id="notes" name="notes" rows="2"></textarea>
      </div>
      <button type="submit" class="btn btn-primary btn-sm">Add to list</button>
    </form>
  </div>
</div>
