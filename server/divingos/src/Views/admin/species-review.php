<div class="stack">
  <h1 class="mt-0">Species Review</h1>
  <p class="muted">User-created species entries awaiting review. Promoting makes an entry visible to every account in the shared catalogue; the original creator and account are kept for provenance.</p>

  <div class="card">
    <?php if (empty($pending)): ?>
      <p class="muted">Nothing pending review.</p>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Common name</th><th>Category</th><th>Created by</th><th>Account</th><th>Submitted</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($pending as $s): ?>
            <tr>
              <td><?= e($s['common_name']) ?><?= $s['scientific_name'] ? ' <em class="muted">(' . e($s['scientific_name']) . ')</em>' : '' ?></td>
              <td><?= e($s['category'] ?? '—') ?></td>
              <td><?= e($s['creator_name'] ?? '—') ?></td>
              <td><?= e($s['account_name'] ?? '—') ?></td>
              <td class="muted"><?= e($s['created_at']) ?></td>
              <td>
                <form method="post" action="<?= e(app_url('admin/species-review/' . $s['id'] . '/promote')) ?>" style="display:inline;margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-sm btn-primary">Promote</button>
                </form>
                <form method="post" action="<?= e(app_url('admin/species-review/' . $s['id'] . '/reject')) ?>" style="display:inline;margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-sm btn-secondary">Reject</button>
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
