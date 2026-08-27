<?php
/**
 * Shared read-only rendering, used by both the authed show.php and the
 * public share view — expects $entry (with dive_* columns joined if
 * dive_id is set) and optional $species (only the authed view passes it;
 * the public route doesn't have an account context to scope that query).
 */
use DivingOS\Core\Support\Markdown;

$species ??= [];
$fmt = static fn ($value, string $suffix = '') => $value === null || $value === '' ? '—' : e((string) $value) . $suffix;
?>
<?php if (!empty($entry['dive_id'])): ?>
  <div class="card">
    <h2 class="mt-0">About this dive</h2>
    <div class="table-scroll">
      <table>
      <tr><th>Date</th><td><?= $fmt($entry['dive_date']) ?></td><th>Site</th><td><?= $fmt($entry['dive_site_name']) ?></td></tr>
      <tr><th>Max depth</th><td><?= $fmt($entry['max_depth_m'], ' m') ?></td><th>Water temp</th><td><?= $fmt($entry['water_temp_c'], ' °C') ?></td></tr>
      <tr><th>Visibility</th><td><?= $fmt($entry['visibility_m'], ' m') ?></td><th>Current</th><td><?= $fmt($entry['current']) ?></td></tr>
    </table>
      </div>
    <?php if (!empty($species)): ?>
      <p style="margin-top:var(--space-3);"><strong>Species seen:</strong> <?= implode(', ', array_map(static fn ($s) => e($s['common_name']), $species)) ?></p>
    <?php endif; ?>
  </div>
<?php endif; ?>

<div class="card">
  <?= Markdown::toHtml($entry['body']) ?>
</div>

<?php if (!empty($entry['highlights']) || !empty($entry['lessons_learned']) || $entry['rating']): ?>
  <div class="card">
    <?php if ($entry['rating']): ?><p><strong>Rating:</strong> <?= str_repeat('★', (int) $entry['rating']) ?></p><?php endif; ?>
    <?php if (!empty($entry['highlights'])): ?><p><strong>Highlights:</strong><br><span style="white-space:pre-wrap;"><?= e($entry['highlights']) ?></span></p><?php endif; ?>
    <?php if (!empty($entry['lessons_learned'])): ?><p><strong>Lessons learned:</strong><br><span style="white-space:pre-wrap;"><?= e($entry['lessons_learned']) ?></span></p><?php endif; ?>
  </div>
<?php endif; ?>
