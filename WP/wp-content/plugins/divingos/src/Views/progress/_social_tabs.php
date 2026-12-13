<?php
/** Tabs shared by the Social pages. Expects: $active (feed|friends). */
$tabs = ['feed' => 'Feed', 'friends' => 'Friends'];
?>
<nav class="tabs" aria-label="Social sections">
  <?php foreach (array_filter($tabs, static fn ($p) => module_on(nav_modules()[$p] ?? ''), ARRAY_FILTER_USE_KEY) as $path => $label): ?>
    <a href="<?= e(app_url($path)) ?>" class="<?= $active === $path ? 'active' : '' ?>"<?= $active === $path ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
  <?php endforeach; ?>
</nav>
