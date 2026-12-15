<?php

use DivingOS\Core\Http\CurrentRequest;

$user = CurrentRequest::user();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= isset($title) ? e($title) . ' — divingOS' : 'divingOS' ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600&family=Caveat:wght@600&display=swap">
  <link rel="stylesheet" href="<?= e(asset('css/base.css')) ?>">
</head>
<body>
  <header class="site-header">
    <div class="container">
      <a class="brand" href="<?= e(app_url()) ?>"><?= brand_mark() ?><span class="brand-name"><span>diving</span>OS</span></a>
      <?php if ($user): ?>
        <button type="button" class="nav-toggle" id="navToggle" aria-label="Menu" aria-expanded="false" aria-controls="navLinks">
          <span></span><span></span><span></span>
        </button>
      <?php endif; ?>
      <ul class="nav-links" id="navLinks">
        <?php if ($user): ?>
          <?php
          // label => [nav_url_segment => label, ...]
          $navGroups = filter_nav_groups([
              'Dive' => ['dives' => 'Dive Log', 'dive-sites' => 'Dive Sites', 'maps' => 'Map', 'dives/import' => 'Import', 'app-import' => 'Phone app'],
              'Plan' => ['trips' => 'Trips'],
              'Explore' => ['species' => 'Species', 'bucket-list' => 'Bucket List'],
              'Gear' => ['equipment' => 'Equipment', 'maintenance' => 'Maintenance'],
              'Journal' => ['journal' => 'Journal', 'media' => 'Media'],
              'Progress' => ['certifications' => 'Certifications', 'goals' => 'Goals', 'statistics' => 'Statistics'],
              'Social' => ['feed' => 'Feed', 'friends' => 'Friends'],
          ]);
          ?>
          <?php foreach ($navGroups as $groupLabel => $links): ?>
            <li class="nav-group">
              <button type="button" class="nav-group-trigger" aria-haspopup="true" aria-expanded="false">
                <?= e($groupLabel) ?> <span class="arrow">&#9660;</span>
              </button>
              <div class="nav-dropdown" role="menu">
                <?php foreach ($links as $path => $label): ?>
                  <a href="<?= e(app_url($path)) ?>" role="menuitem"><?= e($label) ?></a>
                <?php endforeach; ?>
              </div>
            </li>
          <?php endforeach; ?>
          <li class="nav-group align-right">
            <button type="button" class="nav-group-trigger nav-avatar-trigger" aria-haspopup="true" aria-expanded="false" aria-label="Account">
              <span class="avatar"><?= e(initials($user['name'] ?? '')) ?></span> <span class="arrow">&#9660;</span>
            </button>
            <div class="nav-dropdown" role="menu">
              <a href="<?= e(app_url('dashboard')) ?>" role="menuitem">Dashboard</a>
              <a href="<?= e(app_url('profile')) ?>" role="menuitem">Profile</a>
              <a href="<?= e(app_url('profile')) ?>" role="menuitem">Settings</a>
              <?php if (!empty($user['is_platform_admin'])): ?>
                <a href="<?= e(app_url('admin')) ?>" role="menuitem">Admin</a>
              <?php endif; ?>
              <div class="dropdown-divider"></div>
              <form method="post" action="<?= e(app_url('logout')) ?>">
                <?= csrf_field() ?>
                <button type="submit" class="dropdown-link logout" role="menuitem">Logout</button>
              </form>
            </div>
          </li>
        <?php else: ?>
          <li><a href="<?= e(app_url('login')) ?>">Log in</a></li>
          <li><a href="<?= e(app_url('register')) ?>" class="btn btn-sm btn-primary">Sign up</a></li>
        <?php endif; ?>
      </ul>
    </div>
  </header>

  <main class="container" style="padding-top: var(--space-4); padding-bottom: var(--space-4);">
    <?= $content ?>
  </main>

  <footer class="site-footer">
    <div class="container">&copy; <?= date('Y') ?> divingOS — every descent tells a story.</div>
  </footer>

  <script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
