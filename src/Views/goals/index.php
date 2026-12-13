<?php
$typeLabels = [
    'dive_count' => 'Number of dives',
    'dive_type_count' => 'Dives of a specific type',
    'trip_count' => 'Completed trips',
    'certification' => 'Earn a certification',
    'custom' => 'Custom / skill (marked achieved manually)',
];
?>
<div class="stack">
  <div class="page-head">
    <div><h1><?= icon('target') ?> Goals</h1><p class="page-sub">Short/long-term diving goals with progress computed from your logged dives, trips, and certifications.</p></div>
  </div>

  <?= \DivingOS\Core\Http\View::render('progress/_tabs', ['active' => 'goals'], null) ?>

  <?php if (!empty($_GET['goal_error'])): ?>
    <div class="alert alert-error"><?= e($_GET['goal_error']) ?></div>
  <?php endif; ?>

  <div class="card">
    <?php if (empty($goals)): ?>
      <p class="muted">No goals yet — try "Do 50 dives" below.</p>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Goal</th><th>Type</th><th>Progress</th><th>Target date</th><th>Status</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($goals as $goal): ?>
            <tr>
              <td><?= e($goal['title']) ?></td>
              <td><?= e($typeLabels[$goal['goal_type']] ?? $goal['goal_type']) ?><?= $goal['dive_type_filter'] ? ' <span class="muted">(' . e($goal['dive_type_filter']) . ')</span>' : '' ?></td>
              <td><?= (int) $goal['current_count'] ?> / <?= (int) $goal['target_count'] ?> (<?= e((string) $goal['percent']) ?>%)<?= $goal['completion_date'] ? ' <span class="muted">— ' . e($goal['completion_date']) . '</span>' : '' ?></td>
              <td><?= e($goal['target_date'] ?? '—') ?></td>
              <td>
                <?php if ($goal['achieved']): ?>
                  <span class="badge badge-active">Achieved</span>
                <?php elseif ($goal['status'] === 'abandoned'): ?>
                  <span class="badge badge-disabled">Abandoned</span>
                <?php else: ?>
                  <span class="badge badge-planned">In progress</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($goal['goal_type'] === 'custom' && !$goal['achieved'] && $goal['status'] === 'active'): ?>
                  <form method="post" action="<?= e(app_url('goals/' . $goal['id'] . '/achieved')) ?>" style="display:inline;margin:0;">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-secondary">Mark achieved</button>
                  </form>
                <?php endif; ?>
                <?php if ($goal['status'] === 'active' && !$goal['achieved']): ?>
                  <form method="post" action="<?= e(app_url('goals/' . $goal['id'] . '/abandon')) ?>" style="display:inline;margin:0;">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-secondary">Abandon</button>
                  </form>
                <?php elseif ($goal['status'] === 'abandoned'): ?>
                  <form method="post" action="<?= e(app_url('goals/' . $goal['id'] . '/reactivate')) ?>" style="display:inline;margin:0;">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-secondary">Reactivate</button>
                  </form>
                <?php endif; ?>
                <form method="post" action="<?= e(app_url('goals/' . $goal['id'] . '/delete')) ?>" style="display:inline;margin:0;">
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

    <h3>New goal</h3>
    <form method="post" action="<?= e(app_url('goals')) ?>">
      <?= csrf_field() ?>
      <div class="row">
        <div class="form-group" style="flex:1;">
          <label for="title">Title *</label>
          <input type="text" id="title" name="title" placeholder="e.g. Do 50 dives" required>
        </div>
        <div class="form-group">
          <label for="goal_type">Type *</label>
          <select id="goal_type" name="goal_type">
            <?php foreach ($types as $t): ?><option value="<?= e($t) ?>"><?= e($typeLabels[$t] ?? $t) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="target_count">Target count</label>
          <input type="text" id="target_count" name="target_count" placeholder="e.g. 50">
          <small class="muted">Used by "Number of dives" and "Dives of a specific type".</small>
        </div>
        <div class="form-group">
          <label for="dive_type_filter">Dive type</label>
          <select id="dive_type_filter" name="dive_type_filter">
            <option value="">— N/A —</option>
            <?php foreach ($diveTypes as $dt): ?><option value="<?= e($dt) ?>"><?= e($dt) ?></option><?php endforeach; ?>
          </select>
          <small class="muted">Used by "Dives of a specific type" (e.g. Night, Wreck, Deep).</small>
        </div>
        <div class="form-group">
          <label for="related_certification_id">Certification</label>
          <select id="related_certification_id" name="related_certification_id">
            <option value="">— N/A —</option>
            <?php foreach ($certifications as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e(trim(($c['agency'] ?? '') . ' ' . $c['name'])) ?></option><?php endforeach; ?>
          </select>
          <small class="muted">Used by "Earn a certification".</small>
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
      <button type="submit" class="btn btn-primary btn-sm">Add goal</button>
    </form>
  </div>
</div>
