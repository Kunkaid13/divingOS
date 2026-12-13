<?php

use DivingOS\Core\Http\CurrentRequest;

$user = CurrentRequest::user();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= isset($title) ? e($title) . ' — divingOS Admin' : 'divingOS Admin' ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600&family=Caveat:wght@600&display=swap">
  <link rel="stylesheet" href="<?= e(asset('css/base.css')) ?>">
</head>
<body>
  <div class="admin-shell">
    <aside class="admin-sidebar">
      <a class="brand" href="<?= e(app_url('admin')) ?>"><?= brand_mark() ?><span class="brand-name"><span>diving</span>OS</span> <span class="muted" style="font-weight:400;font-size:0.8rem;">Admin</span></a>
      <nav class="stack">
        <a href="<?= e(app_url('admin')) ?>#overview">Overview</a>
        <a href="<?= e(app_url('admin')) ?>#modules">Modules</a>
        <a href="<?= e(app_url('admin')) ?>#flags">Feature flags</a>
        <a href="<?= e(app_url('admin')) ?>#audit">Audit log</a>
        <a href="<?= e(app_url('admin/species-review')) ?>">Species review</a>
        <a href="<?= e(app_url('dashboard')) ?>">&larr; Back to app</a>
      </nav>
    </aside>
    <div class="admin-main">
      <p class="muted" style="margin-top:0;">Signed in as <?= e($user['name'] ?? '') ?></p>
      <?= $content ?>
    </div>
  </div>
</body>
</html>
