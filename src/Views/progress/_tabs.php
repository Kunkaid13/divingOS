<?php
/** Tabs shared by the Progress pages. Expects: $active (statistics|certifications|goals|bucket-list). */
$tabs = ['statistics' => 'Overview', 'certifications' => 'Certifications', 'goals' => 'Goals', 'bucket-list' => 'Bucket list'];
?>
<nav class="tabs" aria-label="Progress sections">
  <?php foreach (array_filter($tabs, static fn ($p) => module_on(nav_modules()[$p] ?? ''), ARRAY_FILTER_USE_KEY) as $path => $label): ?>
    <a href="<?= e(app_url($path)) ?>" class="<?= $active === $path ? 'active' : '' ?>"<?= $active === $path ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
  <?php endforeach; ?>
</nav>
