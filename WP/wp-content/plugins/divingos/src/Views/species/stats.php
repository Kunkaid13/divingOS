<div class="stack">
  <div class="page-head">
    <div><h1><?= icon('chart') ?> Species Stats</h1><p class="page-sub">What you see most, and what you have seen only once</p></div>
  </div>

  <div class="card">
    <div class="stat-row">
      <div class="stat-tile"><div class="value"><?= (int) $stats['total_seen'] ?> / <?= (int) $stats['total_catalogue'] ?></div><div class="label">Species seen</div></div>
      <div class="stat-tile"><div class="value"><?= (int) $stats['total_wanted'] ?></div><div class="label">Wanted</div></div>
      <div class="stat-tile"><div class="value"><?= e((string) $stats['percent_complete']) ?>%</div><div class="label">Catalogue complete</div></div>
      <div class="stat-tile"><div class="value"><?= (int) $stats['new_this_year'] ?></div><div class="label">New this year</div></div>
    </div>
  </div>

  <div class="row">
    <div class="card" style="flex:1;">
      <h2 class="mt-0">Most frequently encountered</h2>
      <?php if (empty($stats['most_frequent'])): ?>
        <p class="muted">No encounters logged yet.</p>
      <?php else: ?>
        <div class="table-scroll">
      <table>
          <thead><tr><th>Species</th><th>Encounters</th></tr></thead>
          <tbody>
            <?php foreach ($stats['most_frequent'] as $row): ?>
              <tr><td><a href="<?= e(app_url('species/' . $row['id'])) ?>"><?= e($row['common_name']) ?></a></td><td><?= (int) $row['encounter_count'] ?></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>

    <div class="card" style="flex:1;">
      <h2 class="mt-0">Rare/uncommon (only seen once)</h2>
      <?php if (empty($stats['rare'])): ?>
        <p class="muted">None yet.</p>
      <?php else: ?>
        <ul>
          <?php foreach ($stats['rare'] as $row): ?>
            <li><a href="<?= e(app_url('species/' . $row['id'])) ?>"><?= e($row['common_name']) ?></a></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>

  <div class="row">
    <div class="card" style="flex:1;">
      <h2 class="mt-0">By country</h2>
      <?php if (empty($stats['by_country'])): ?><p class="muted">No dive-linked encounters yet.</p><?php else: ?>
        <div class="table-scroll">
      <table><tbody>
          <?php foreach ($stats['by_country'] as $row): ?>
            <tr><td><?= e($row['country']) ?></td><td><?= (int) $row['species_count'] ?> species</td></tr>
          <?php endforeach; ?>
        </tbody></table>
      </div>
      <?php endif; ?>
    </div>
    <div class="card" style="flex:1;">
      <h2 class="mt-0">By dive site</h2>
      <?php if (empty($stats['by_dive_site'])): ?><p class="muted">No dive-linked encounters yet.</p><?php else: ?>
        <div class="table-scroll">
      <table><tbody>
          <?php foreach ($stats['by_dive_site'] as $row): ?>
            <tr><td><?= e($row['site_name']) ?></td><td><?= (int) $row['species_count'] ?> species</td></tr>
          <?php endforeach; ?>
        </tbody></table>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="row">
    <div class="card" style="flex:1;">
      <h2 class="mt-0">By dive type</h2>
      <?php if (empty($stats['by_dive_type'])): ?><p class="muted">No dive-linked encounters yet.</p><?php else: ?>
        <div class="table-scroll">
      <table><tbody>
          <?php foreach ($stats['by_dive_type'] as $row): ?>
            <tr><td><?= e($row['dive_type']) ?></td><td><?= (int) $row['species_count'] ?> species</td></tr>
          <?php endforeach; ?>
        </tbody></table>
      </div>
      <?php endif; ?>
    </div>
    <div class="card" style="flex:1;">
      <h2 class="mt-0">By trip</h2>
      <?php if (empty($stats['by_trip'])): ?><p class="muted">No trip-linked encounters yet.</p><?php else: ?>
        <div class="table-scroll">
      <table><tbody>
          <?php foreach ($stats['by_trip'] as $row): ?>
            <tr><td><?= module_link('trip.planning', 'trips/' . $row['trip_id'], (string) $row['trip_name']) ?></td><td><?= (int) $row['species_count'] ?> species</td></tr>
          <?php endforeach; ?>
        </tbody></table>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <a href="<?= e(app_url('species')) ?>" class="btn btn-secondary">&larr; Back to Species</a>
</div>
