<?php
$relationshipLabels = [
    'none' => 'Add friend',
    'pending_sent' => 'Requested',
    'pending_received' => 'Respond below',
    'friends' => 'Friends',
    'declined' => 'Add friend',
    'blocked' => 'Unavailable',
    'self' => 'You',
];
?>
<div class="stack">
  <div class="page-head">
    <div><h1><?= icon('users') ?> Friends</h1><p class="page-sub">Find divers you know — a request only connects you once they accept</p></div>
  </div>

  <?= \DivingOS\Core\Http\View::render('progress/_social_tabs', ['active' => 'friends'], null) ?>

  <?php if (!empty($_GET['friend_error'])): ?>
    <div class="alert alert-error"><?= e($_GET['friend_error']) ?></div>
  <?php endif; ?>

  <div class="card">
    <h3 class="mt-0">Find people</h3>
    <form method="get" action="<?= e(app_url('friends')) ?>">
      <div class="row">
        <div class="form-group" style="flex:1;">
          <label for="q">Name or email</label>
          <input type="text" id="q" name="q" value="<?= e($query) ?>" placeholder="Search everyone…">
        </div>
        <div class="form-group" style="align-self:flex-end;">
          <button type="submit" class="btn btn-sm btn-primary">Search</button>
        </div>
      </div>
    </form>

    <?php if ($query !== ''): ?>
      <?php if (empty($results)): ?>
        <p class="muted">No one matched "<?= e($query) ?>".</p>
      <?php else: ?>
        <div class="table-scroll">
        <table>
          <thead><tr><th>Name</th><th>Email</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($results as $person): ?>
              <tr>
                <td><?= e($person['name']) ?></td>
                <td class="muted"><?= e($person['email']) ?></td>
                <td>
                  <?php if ($person['relationship'] === 'none' || $person['relationship'] === 'declined'): ?>
                    <form method="post" action="<?= e(app_url('friends/request')) ?>" style="display:inline;margin:0;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="user_id" value="<?= (int) $person['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-primary">Add friend</button>
                    </form>
                  <?php elseif ($person['relationship'] === 'pending_received'): ?>
                    <form method="post" action="<?= e(app_url('friends/' . $person['friendship_id'] . '/accept')) ?>" style="display:inline;margin:0;">
                      <?= csrf_field() ?>
                      <button type="submit" class="btn btn-sm btn-primary">Accept request</button>
                    </form>
                  <?php else: ?>
                    <span class="badge badge-<?= $person['relationship'] === 'friends' ? 'active' : 'disabled' ?>"><?= e($relationshipLabels[$person['relationship']] ?? $person['relationship']) ?></span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <?php if (!empty($incoming)): ?>
    <div class="card">
      <h3 class="mt-0">Friend requests</h3>
      <div class="table-scroll">
      <table>
        <thead><tr><th>From</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($incoming as $req): ?>
            <tr>
              <td><?= e($req['name']) ?> <span class="muted">(<?= e($req['email']) ?>)</span></td>
              <td>
                <form method="post" action="<?= e(app_url('friends/' . $req['friendship_id'] . '/accept')) ?>" style="display:inline;margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-sm btn-primary">Accept</button>
                </form>
                <form method="post" action="<?= e(app_url('friends/' . $req['friendship_id'] . '/decline')) ?>" style="display:inline;margin:0;">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-sm btn-secondary">Decline</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    </div>
  <?php endif; ?>

  <div class="card">
    <h3 class="mt-0">Your friends (<?= count($friends) ?>)</h3>
    <?php if (empty($friends)): ?>
      <p class="muted">No friends yet — search above to send your first request.</p>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Name</th><th>Email</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($friends as $friend): ?>
            <tr>
              <td><?= e($friend['name']) ?></td>
              <td class="muted"><?= e($friend['email']) ?></td>
              <td>
                <form method="post" action="<?= e(app_url('friends/' . $friend['id'] . '/remove')) ?>" style="display:inline;margin:0;" onsubmit="return confirm('Remove this friend?');">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-sm btn-secondary">Remove</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>
  </div>

  <?php if (!empty($outgoing)): ?>
    <div class="card">
      <h3 class="mt-0">Sent requests</h3>
      <ul>
        <?php foreach ($outgoing as $req): ?>
          <li><?= e($req['name']) ?> <span class="muted">— awaiting response</span></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>
</div>
