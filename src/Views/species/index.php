<div class="stack">
  <div class="row" style="justify-content:space-between;align-items:center;">
    <h1 class="mt-0">Species</h1>
    <div class="row">
      <a href="<?= e(app_url('species/goals')) ?>" class="btn btn-secondary">Goals</a>
      <a href="<?= e(app_url('species/stats')) ?>" class="btn btn-secondary">Stats</a>
      <a href="<?= e(app_url('species/create')) ?>" class="btn btn-primary">Add custom species</a>
    </div>
  </div>

  <div class="row">
    <div class="stat-tile"><div class="value"><?= (int) $statusCounts['Not Seen'] ?></div><div class="label">Not Seen</div></div>
    <div class="stat-tile"><div class="value"><?= (int) $statusCounts['Wanted'] ?></div><div class="label">Wanted</div></div>
    <div class="stat-tile"><div class="value"><?= (int) $statusCounts['Seen'] ?></div><div class="label">Seen</div></div>
    <div class="stat-tile"><div class="value"><?= (int) $statusCounts['Frequently Seen'] ?></div><div class="label">Frequently Seen</div></div>
  </div>

  <div class="card">
    <form method="get" action="<?= e(app_url('species')) ?>" class="row" style="align-items:end;">
      <div class="form-group">
        <label for="category">Category</label>
        <select id="category" name="category">
          <option value="">All</option>
          <?php foreach ($categories as $opt): ?>
            <option value="<?= e($opt) ?>" <?= ($filters['category'] ?? '') === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="difficulty">Difficulty</label>
        <select id="difficulty" name="difficulty">
          <option value="">All</option>
          <?php foreach ($difficulties as $opt): ?>
            <option value="<?= e($opt) ?>" <?= ($filters['difficulty'] ?? '') === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="habitat">Habitat contains</label>
        <input type="text" id="habitat" name="habitat" value="<?= e($filters['habitat'] ?? '') ?>">
      </div>
      <div class="form-group" style="flex:1;">
        <label for="search">Search name</label>
        <input type="text" id="search" name="search" value="<?= e($filters['search'] ?? '') ?>">
      </div>
      <div class="form-group">
        <button type="submit" class="btn btn-primary">Filter</button>
        <a href="<?= e(app_url('species')) ?>" class="btn btn-secondary">Reset</a>
      </div>
    </form>
  </div>

  <div class="card">
    <?php if (empty($species)): ?>
      <p class="muted">No species match these filters.</p>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Common name</th><th>Scientific name</th><th>Category</th><th>Difficulty</th><th>Status</th><th>Encounters</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($species as $s): ?>
            <tr>
              <td>
                <a href="<?= e(app_url('species/' . $s['id'])) ?>"><?= e($s['common_name']) ?></a>
                <?= $s['is_group'] ? '<span class="badge badge-planned">Group</span>' : '' ?>
                <?= $s['account_id'] === null ? '' : '<span class="badge badge-planned">Custom</span>' ?>
              </td>
              <td><em><?= e($s['scientific_name'] ?? '—') ?></em></td>
              <td><?= e($s['category'] ?? '—') ?></td>
              <td><?= e($s['difficulty'] ?? '—') ?></td>
              <td><span class="badge badge-<?= e($s['status']['badge']) ?>"><?= e($s['status']['label']) ?></span></td>
              <td><?= (int) $s['encounter_count'] ?></td>
              <td>
                <form method="post" action="<?= e(app_url('species/' . $s['id'] . '/wanted/toggle')) ?>" style="display:inline;margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-sm btn-secondary"><?= $s['is_wanted'] ? '★ Wanted' : '☆ Want it' ?></button>
                </form>
                <?php if ($s['is_editable']): ?>
                  <a href="<?= e(app_url('species/' . $s['id'] . '/edit')) ?>" class="btn btn-sm btn-secondary">Edit</a>
                  <form method="post" action="<?= e(app_url('species/' . $s['id'] . '/delete')) ?>" onsubmit="return confirm('Delete this species entry?');" style="display:inline;margin:0;">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-secondary" style="color:var(--color-danger);">Delete</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>
  </div>
</div>
