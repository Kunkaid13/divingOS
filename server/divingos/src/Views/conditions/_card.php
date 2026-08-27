<?php
/**
 * Shared Weather/Tides/Moon-phase card (brief §17), embedded on Dive Sites
 * and Trips show pages. Expects: $conditions (ConditionsService::forLocation()
 * result, or null if there are no coordinates to look up), $weatherEnabled,
 * $tidesEnabled, optional $heading (defaults to "Conditions").
 */
$heading = $heading ?? 'Conditions';
$fmtTime = static fn (?string $iso) => $iso ? e(substr($iso, -5)) : '—';
?>
<?php if ($weatherEnabled || $tidesEnabled): ?>
  <div class="card">
    <h2 class="mt-0"><?= e($heading) ?></h2>

    <?php if ($conditions === null): ?>
      <p class="muted">No coordinates on file for this location — add GPS coordinates to see weather/tide conditions.</p>
    <?php else: ?>

      <?php if ($weatherEnabled): ?>
        <h3>Weather</h3>
        <?php $w = $conditions['weather']; ?>
        <?php if ($w === null): ?>
          <p class="muted">Weather data isn't available for this date (the provider's forecast horizon is limited).</p>
        <?php else: ?>
          <div class="table-scroll">
      <table>
            <tr>
              <th>Temperature</th><td><span class="readout"><?= $w['temperature_c'] !== null ? round($w['temperature_c'], 1) . ' °C' : '—' ?></span></td>
              <th>Wind</th><td><span class="readout"><?= $w['wind_speed_kmh'] !== null ? round($w['wind_speed_kmh']) . ' km/h' . ($w['wind_direction_deg'] !== null ? ' @ ' . round($w['wind_direction_deg']) . '°' : '') : '—' ?></span></td>
            </tr>
            <tr>
              <th>Visibility</th><td><span class="readout"><?= $w['visibility_km'] !== null ? $w['visibility_km'] . ' km' : '—' ?></span></td>
              <th>Swell</th><td><span class="readout"><?= $w['swell_height_m'] !== null ? $w['swell_height_m'] . ' m' . ($w['swell_period_s'] !== null ? ' @ ' . round($w['swell_period_s']) . 's' : '') : '—' ?></span></td>
            </tr>
            <tr>
              <th>Sunrise</th><td><span class="readout"><?= $fmtTime($w['sunrise']) ?></span></td>
              <th>Sunset</th><td><span class="readout"><?= $fmtTime($w['sunset']) ?></span></td>
            </tr>
          </table>
      </div>
          <p class="muted" style="font-size:0.85em;">Source: <?= e($w['source']) ?>, for <?= e($w['as_of']) ?></p>
        <?php endif; ?>
      <?php endif; ?>

      <?php if ($tidesEnabled): ?>
        <h3>Tides</h3>
        <?php $t = $conditions['tides']; ?>
        <?php if ($t === null || empty($t['available'])): ?>
          <p class="muted"><?= e($t['message'] ?? 'Tide data unavailable.') ?></p>
        <?php else: ?>
          <p><strong>High:</strong> <span class="readout"><?= e(implode(', ', $t['high_tides'])) ?: '—' ?></span> &nbsp; <strong>Low:</strong> <span class="readout"><?= e(implode(', ', $t['low_tides'])) ?: '—' ?></span></p>
        <?php endif; ?>
      <?php endif; ?>

      <h3>Moon phase</h3>
      <p><?= e($conditions['moon_phase']['phase']) ?> (<?= (int) $conditions['moon_phase']['illumination_percent'] ?>% illuminated)</p>
    <?php endif; ?>
  </div>
<?php endif; ?>
