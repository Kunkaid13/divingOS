<div class="stack">
  <div class="page-head">
    <div><h1><?= icon('award') ?> Certifications</h1><p class="page-sub">Your certifications and where they lead</p></div>
    <a href="<?= e(app_url('certifications/create')) ?>" class="btn btn-primary"><?= icon('plus') ?> Add certification</a>
  </div>

  <?= \DivingOS\Core\Http\View::render('progress/_tabs', ['active' => 'certifications'], null) ?>

  <?php if (!empty($chains)): ?>
    <div class="card">
      <h2 class="mt-0">Progression path</h2>
      <?php foreach ($chains as $chain): ?>
        <?php if (count($chain) < 2) continue; ?>
        <p><?= implode(' <span class="muted">&rarr;</span> ', array_map(static fn ($c) => e($c['name']), $chain)) ?></p>
      <?php endforeach; ?>
      <?php if (count(array_filter($chains, static fn ($c) => count($c) >= 2)) === 0): ?>
        <p class="muted">Link a certification to one it "builds on" (edit it) to see a progression path here.</p>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <div class="card">
    <?php if (empty($items)): ?>
      <p class="muted">No certifications yet. <a href="<?= e(app_url('certifications/create')) ?>">Add your first one</a>.</p>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Certification</th><th>Agency</th><th>Issued</th><th>Status</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($items as $item): ?>
            <tr>
              <td><a href="<?= e(app_url('certifications/' . $item['id'])) ?>"><?= e($item['name']) ?></a></td>
              <td><?= e($item['agency'] ?? '—') ?></td>
              <td><?= e($item['issue_date'] ?? '—') ?></td>
              <td><span class="badge badge-<?= e($item['expiry_status']['badge']) ?>"><?= e($item['expiry_status']['label']) ?></span></td>
              <td>
                <a href="<?= e(app_url('certifications/' . $item['id'] . '/edit')) ?>" class="icon-btn" title="Edit" aria-label="Edit"><?= icon('edit') ?></a>
                <form method="post" action="<?= e(app_url('certifications/' . $item['id'] . '/delete')) ?>" onsubmit="return confirm('Delete this certification?');" style="display:inline;margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="icon-btn danger" title="Delete" aria-label="Delete"><?= icon('trash') ?></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>
  </div>
</div>
