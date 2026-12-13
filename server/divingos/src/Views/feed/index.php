<div class="stack">
  <h1 class="mt-0">Feed</h1>
  <p class="muted">Public posts are visible to everyone on divingOS. Friends-only posts are visible to you and your accepted friends.</p>

  <?php if (!empty($_GET['post_error'])): ?>
    <div class="alert alert-error"><?= e($_GET['post_error']) ?></div>
  <?php endif; ?>
  <?php if (!empty($_GET['comment_error'])): ?>
    <div class="alert alert-error"><?= e($_GET['comment_error']) ?></div>
  <?php endif; ?>
  <?php if (!empty($_GET['share_error'])): ?>
    <div class="alert alert-error"><?= e($_GET['share_error']) ?></div>
  <?php endif; ?>
  <?php if (!empty($_GET['shared'])): ?>
    <div class="alert alert-success">Shared to your feed.</div>
  <?php endif; ?>

  <div class="card">
    <form method="post" action="<?= e(app_url('feed')) ?>">
      <?= csrf_field() ?>
      <div class="form-group">
        <label for="body">Share something</label>
        <textarea id="body" name="body" rows="3" placeholder="What's happening?" required></textarea>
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
          <button type="submit" class="btn btn-sm btn-primary">Post</button>
        </div>
      </div>
    </form>
  </div>

  <?php if (empty($posts)): ?>
    <div class="card"><p class="muted">Nothing here yet — be the first to post.</p></div>
  <?php endif; ?>

  <?php foreach ($posts as $post): ?>
    <div class="card">
      <div class="row" style="justify-content:space-between;align-items:center;">
        <div>
          <strong><?= e($post['author_name']) ?></strong>
          <span class="badge badge-<?= $post['visibility'] === 'public' ? 'active' : 'disabled' ?>"><?= $post['visibility'] === 'public' ? 'Public' : 'Friends only' ?></span>
        </div>
        <span class="muted" style="font-size:0.85em;"><?= e($post['created_at']) ?></span>
      </div>

      <?php if (!empty($post['body'])): ?>
        <p><?= nl2br(e($post['body'])) ?></p>
      <?php endif; ?>

      <?php if (!empty($post['shared']) && $post['shared']['type'] === 'dive'): $s = $post['shared']; ?>
        <div class="card" style="background: var(--color-surface-alt);">
          <div class="row" style="justify-content:space-between;align-items:center;">
            <strong>🤿 <a href="<?= e(app_url('dives/' . $s['diveId'])) ?>">Dive <?= $s['diveNumber'] !== null ? '#' . e((string) $s['diveNumber']) : '' ?> — <?= e($s['siteName'] ?? 'Unknown site') ?></a></strong>
            <span class="muted"><?= e((string) $s['diveDate']) ?></span>
          </div>
          <div class="row" style="gap: var(--space-3); margin-top: var(--space-1);">
            <?php if ($s['maxDepth'] !== null): ?><span class="readout"><?= e((string) $s['maxDepth']) ?> <?= e($s['depthLabel']) ?></span><?php endif; ?>
            <?php if ($s['durationMinutes'] !== null): ?><span class="readout"><?= (int) $s['durationMinutes'] ?> min</span><?php endif; ?>
            <?php if ($s['waterTemp'] !== null): ?><span class="readout"><?= e((string) $s['waterTemp']) ?> <?= e($s['tempLabel']) ?></span><?php endif; ?>
          </div>
          <?php if (!empty($s['conditions'])): ?><p class="muted" style="margin-bottom:0;"><?= e(implode(' · ', $s['conditions'])) ?></p><?php endif; ?>
          <?php if (!empty($s['buddy'])): ?><p class="muted" style="margin-bottom:0;">With <?= e($s['buddy']) ?></p><?php endif; ?>
          <?php if (!empty($s['speciesSeen'])): ?>
            <p style="margin-bottom:0;">Species seen: <?= e(implode(', ', array_column($s['speciesSeen'], 'common_name'))) ?></p>
          <?php endif; ?>
          <?php if (!empty($s['photos'])): ?>
            <div class="row" style="margin-top: var(--space-2); gap: var(--space-1); flex-wrap: wrap;">
              <?php foreach (array_slice($s['photos'], 0, 6) as $photo): ?>
                <img src="<?= e(app_url('media/' . $photo['id'] . '/thumb')) ?>" alt="" style="width:80px;height:80px;object-fit:cover;border-radius:var(--radius-sm);">
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      <?php elseif (!empty($post['shared']) && $post['shared']['type'] === 'trip'): $s = $post['shared']; ?>
        <div class="card" style="background: var(--color-surface-alt);">
          <?php if (!empty($s['heroMediaId'])): ?>
            <img src="<?= e(app_url('media/' . $s['heroMediaId'] . '/thumb')) ?>" alt="" style="width:100%;max-height:220px;object-fit:cover;border-radius:var(--radius-sm);margin-bottom:var(--space-2);">
          <?php endif; ?>
          <div class="row" style="justify-content:space-between;align-items:center;">
            <strong>🌊 <a href="<?= e(app_url('trips/' . $s['tripId'])) ?>"><?= e($s['name']) ?></a></strong>
            <span class="badge badge-<?= $s['status'] === 'Completed' ? 'active' : 'planned' ?>"><?= e($s['status']) ?></span>
          </div>
          <p class="muted" style="margin-bottom:0;">
            <?= e($s['destination'] ?? $s['country'] ?? '—') ?>
            <?php if (!empty($s['startDate'])): ?> · <?= e((string) $s['startDate']) ?><?php if (!empty($s['endDate'])): ?> – <?= e((string) $s['endDate']) ?><?php endif; ?><?php endif; ?>
          </p>
          <div class="row" style="gap: var(--space-3); margin-top: var(--space-1);">
            <span class="readout"><?= (int) $s['diveCount'] ?> dives</span>
            <span class="readout"><?= (int) $s['sitesVisited'] ?> sites</span>
            <span class="readout"><?= (int) $s['speciesEncountered'] ?> species</span>
          </div>
          <?php if ($s['finalRating'] !== null): ?>
            <p style="margin-bottom:0;"><?= str_repeat('★', $s['finalRating']) . str_repeat('☆', 5 - $s['finalRating']) ?><?php if ($s['wouldReturn'] === true): ?> · Would return<?php endif; ?></p>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <div class="row" style="gap: var(--space-2);">
        <form method="post" action="<?= e(app_url('feed/' . $post['id'] . '/like')) ?>" style="display:inline;margin:0;">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-sm btn-secondary"><?= $post['liked_by_me'] ? '♥ Liked' : '♡ Like' ?> (<?= (int) $post['like_count'] ?>)</button>
        </form>
        <?php if ((int) $post['user_id'] === $currentUserId): ?>
          <form method="post" action="<?= e(app_url('feed/' . $post['id'] . '/delete')) ?>" style="display:inline;margin:0;" onsubmit="return confirm('Delete this post?');">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-sm btn-secondary">Delete</button>
          </form>
        <?php endif; ?>
      </div>

      <?php if (!empty($post['comments'])): ?>
        <div class="stack" style="margin-top: var(--space-2); gap: var(--space-1);">
          <?php foreach ($post['comments'] as $comment): ?>
            <div style="font-size:0.9em;">
              <strong><?= e($comment['author_name']) ?>:</strong> <?= e($comment['body']) ?>
              <?php if ((int) $comment['user_id'] === $currentUserId): ?>
                <form method="post" action="<?= e(app_url('feed/' . $post['id'] . '/comments/' . $comment['id'] . '/delete')) ?>" style="display:inline;margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-sm btn-secondary" style="padding:0 6px;">×</button>
                </form>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form method="post" action="<?= e(app_url('feed/' . $post['id'] . '/comment')) ?>" style="margin-top: var(--space-2);">
        <?= csrf_field() ?>
        <div class="row">
          <input type="text" name="body" placeholder="Write a comment…" style="flex:1;" required>
          <button type="submit" class="btn btn-sm btn-secondary">Comment</button>
        </div>
      </form>
    </div>
  <?php endforeach; ?>
</div>
