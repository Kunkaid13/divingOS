<?php
/**
 * Trip Album shell (albem_spec.md §5/§9 "TripAlbum"). Deliberately minimal
 * chrome compared to layouts/app.php — no nav dropdowns, no dashboard
 * furniture — so the album reads as its own expedition-journal artifact
 * rather than another page in the app. Expects: $content, $title, $trip.
 */
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= isset($title) ? e($title) : 'Expedition Album' ?> — divingOS</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Source+Sans+3:wght@400;600;700&family=JetBrains+Mono:wght@500;600&family=Caveat:wght@600&display=swap">
  <link rel="stylesheet" href="<?= e(asset('css/base.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('css/album.css')) ?>">
</head>
<body>
  <div class="album-topbar screen-only">
    <a href="<?= e(app_url('trips/' . $trip['id'])) ?>">&larr; Back to trip</a>
    <span class="album-topbar-title"><?= e($trip['name']) ?> — Expedition Album</span>
    <button type="button" class="btn btn-sm btn-secondary" onclick="window.print()">🖨️ Print / Save as PDF</button>
  </div>

  <?= $content ?>
</body>
</html>
