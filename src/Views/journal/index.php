<div class="stack">
  <div class="row" style="justify-content:space-between;align-items:center;">
    <h1 class="mt-0">Journal</h1>
    <a href="<?= e(app_url('journal/create')) ?>" class="btn btn-primary">Write an entry</a>
  </div>

  <div class="card">
    <?php if (empty($entries)): ?>
      <p class="muted">No journal entries yet. <a href="<?= e(app_url('journal/create')) ?>">Write your first one</a>.</p>
    <?php else: ?>
      <table>
        <thead><tr><th>Title</th><th>Dive</th><th>Rating</th><th>Visibility</th><th>Written</th></tr></thead>
        <tbody>
          <?php foreach ($entries as $entry): ?>
            <tr>
              <td><a href="<?= e(app_url('journal/' . $entry['id'])) ?>"><?= e($entry['title']) ?></a></td>
              <td><?= $entry['dive_id'] ? '<a href="' . e(app_url('dives/' . $entry['dive_id'])) . '">#' . e((string) ($entry['dive_number'] ?? $entry['dive_id'])) . ' — ' . e($entry['dive_site_name']) . '</a>' : '<span class="muted">Standalone</span>' ?></td>
              <td><?= $entry['rating'] ? str_repeat('★', (int) $entry['rating']) : '—' ?></td>
              <td><span class="badge badge-<?= $entry['visibility'] === 'private' ? 'planned' : 'active' ?>"><?= e(ucfirst($entry['visibility'])) ?></span></td>
              <td class="muted"><?= e($entry['created_at']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
