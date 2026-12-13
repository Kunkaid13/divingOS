<div class="stack">
  <div class="page-head">
    <div><h1><?= icon('target') ?> Species Goals</h1><p class="page-sub">Creatures you want to find</p></div>
  </div>
  <?php if (!empty($_GET['goal_error'])): ?>
    <div class="alert alert-error"><?= e($_GET['goal_error']) ?></div>
  <?php endif; ?>

  <div class="card">
    <?php if (empty($goals)): ?>
      <p class="muted">No goals yet — try "See 100 species" below.</p>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Goal</th><th>Progress</th><th>Status</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($goals as $goal): ?>
            <tr>
              <td><?= e($goal['title']) ?><?= $goal['category_filter'] ? ' <span class="muted">(' . e($goal['category_filter']) . ')</span>' : '' ?></td>
              <td><?= (int) $goal['current_count'] ?> / <?= (int) $goal['target_count'] ?> (<?= e((string) $goal['percent']) ?>%)</td>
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
                <?php if ($goal['status'] === 'active' && !$goal['achieved']): ?>
                  <form method="post" action="<?= e(app_url('species/goals/' . $goal['id'] . '/abandon')) ?>" style="display:inline;margin:0;">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-secondary">Abandon</button>
                  </form>
                <?php endif; ?>
                <form method="post" action="<?= e(app_url('species/goals/' . $goal['id'] . '/delete')) ?>" style="display:inline;margin:0;">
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
    <form method="post" action="<?= e(app_url('species/goals')) ?>">
      <?= csrf_field() ?>
      <div class="row">
        <div class="form-group" style="flex:1;">
          <label for="title">Title *</label>
          <input type="text" id="title" name="title" placeholder="e.g. See 100 species" required>
        </div>
        <div class="form-group">
          <label for="target_count">Target count *</label>
          <input type="text" id="target_count" name="target_count" placeholder="100" required>
        </div>
        <div class="form-group">
          <label for="category_filter">Category (optional)</label>
          <select id="category_filter" name="category_filter">
            <option value="">Any</option>
            <?php foreach ($categories as $opt): ?><option value="<?= e($opt) ?>"><?= e($opt) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="target_date">Target date</label>
          <input type="date" id="target_date" name="target_date">
        </div>
      </div>
      <button type="submit" class="btn btn-primary btn-sm">Add goal</button>
    </form>
  </div>

  <a href="<?= e(app_url('species')) ?>" class="btn btn-secondary">&larr; Back to Species</a>
</div>
