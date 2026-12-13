<div class="stack">
  <div class="page-head">
    <div><h1><?= icon('feed') ?> Feed</h1><p class="page-sub">Connect with fellow divers</p></div>
  </div>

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

  <?= \DivingOS\Core\Http\View::render('progress/_social_tabs', ['active' => 'feed'], null) ?>

  <div class="layout-aside">
  <div class="stack">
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
        <div class="post-head">
          <span class="avatar"><?= e(initials($post['author_name'])) ?></span>
          <span class="who"><strong><?= e($post['author_name']) ?></strong><span><?= e(date('j M Y, H:i', strtotime($post['created_at']))) ?></span></span>
        </div>
        <span class="badge badge-<?= $post['visibility'] === 'public' ? 'active' : 'planned' ?>"><?= $post['visibility'] === 'public' ? 'Public' : 'Friends only' ?></span>
      </div>

      <?php if (!empty($post['body'])): ?>
        <p><?= nl2br(e($post['body'])) ?></p>
      <?php endif; ?>

      <?php if (!empty($post['shared']) && $post['shared']['type'] === 'dive'): $s = $post['shared']; ?>
        <div class="card">
          <div class="row" style="justify-content:space-between;align-items:center;">
            <strong><?= icon('dive') ?> <a href="<?= e(app_url('dives/' . $s['diveId'])) ?>">Dive <?= $s['diveNumber'] !== null ? '#' . e((string) $s['diveNumber']) : '' ?> — <?= e($s['siteName'] ?? 'Unknown site') ?></a></strong>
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
        <div class="card">
          <?php if (!empty($s['heroMediaId'])): ?>
            <img src="<?= e(app_url('media/' . $s['heroMediaId'] . '/thumb')) ?>" alt="" style="width:100%;max-height:220px;object-fit:cover;border-radius:var(--radius-sm);margin-bottom:var(--space-2);">
          <?php endif; ?>
          <div class="row" style="justify-content:space-between;align-items:center;">
            <strong><?= icon('plane') ?> <a href="<?= e(app_url('trips/' . $s['tripId'])) ?>"><?= e($s['name']) ?></a></strong>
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
          <button type="submit" class="btn btn-sm btn-secondary"<?= $post['liked_by_me'] ? ' style="color:var(--color-danger);border-color:rgba(255,113,137,.4);"' : '' ?>><?= icon('heart') ?> <?= (int) $post['like_count'] ?></button>
        </form>
        <?php if ((int) $post['user_id'] === $currentUserId): ?>
          <form method="post" action="<?= e(app_url('feed/' . $post['id'] . '/delete')) ?>" style="display:inline;margin:0;" onsubmit="return confirm('Delete this post?');">
            <?= csrf_field() ?>
            <button type="submit" class="icon-btn danger" title="Delete post" aria-label="Delete post"><?= icon('trash') ?></button>
          </form>
        <?php endif; ?>
        <span class="post-stats"><span><?= icon('comment') ?> <?= count($post['comments']) ?></span></span>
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

  <aside class="stack">
    <div class="card">
      <h2 class="section-label">Suggested divers <a href="<?= e(app_url('friends')) ?>">Find people</a></h2>
      <?php if (empty($suggestions)): ?>
        <p class="muted mb-0" style="font-size:.88rem;">No suggestions right now. <a href="<?= e(app_url('friends')) ?>">Search for divers you know</a>.</p>
      <?php else: ?>
        <?php foreach ($suggestions as $person): ?>
          <div class="person-row">
            <span class="avatar"><?= e(initials($person['name'])) ?></span>
            <span class="who"><strong><?= e($person['name']) ?></strong><span><?= (int) $person['public_posts'] ?> public post<?= (int) $person['public_posts'] === 1 ? '' : 's' ?></span></span>
            <form method="post" action="<?= e(app_url('friends/request')) ?>" style="margin:0;">
              <?= csrf_field() ?>
              <input type="hidden" name="user_id" value="<?= (int) $person['id'] ?>">
              <button type="submit" class="btn btn-sm btn-primary">Add friend</button>
            </form>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
    <a class="card" href="<?= e(app_url('friends')) ?>">
      <div class="stat-tile" style="box-shadow:none;background:none;border:none;padding:0;"><?= icon('users') ?><div><div class="value"><?= (int) $friendCount ?></div><div class="label">Friends &middot; manage requests</div></div></div>
    </a>
  </aside>
  </div>
</div>
