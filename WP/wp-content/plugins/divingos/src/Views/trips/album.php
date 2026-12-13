<?php
use DivingOS\Core\Support\Units;

$stats = $statistics;
$system = $measurementSystem;

$fmtBottomTime = static function (int $minutes): string {
    if ($minutes <= 0) {
        return '0m';
    }
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;

    return $h > 0 ? "{$h}h {$m}m" : "{$m}m";
};

$dateRange = static function (array $trip): ?string {
    if (empty($trip['start_date'])) {
        return null;
    }
    $range = $trip['start_date'];
    if (!empty($trip['end_date']) && $trip['end_date'] !== $trip['start_date']) {
        $range .= ' – ' . $trip['end_date'];
    }

    return $range;
};

$depthLabel = Units::depthLabel($system);
$maxDepthDisplay = $stats['maxDepth'] !== null ? round(Units::depthToDisplay($stats['maxDepth'], $system), 1) . $depthLabel : null;

$destinationLine = trim(implode(', ', array_filter([$trip['destination'], $trip['country']])));
?>
<section class="album-cover"<?php if (!empty($heroImage)): ?> style="background-image:url('<?= e(app_url('media/' . $heroImage['id'] . '/file')) ?>');"<?php endif; ?>>
  <?php if ($trip['status'] !== 'Completed'): ?>
    <span class="badge cover-status" style="background:rgba(244,251,252,0.15);color:#f4fbfc;"><?= e($trip['status']) ?></span>
  <?php endif; ?>
  <div class="eyebrow">Expedition</div>
  <h1><?= e($trip['name']) ?></h1>
  <?php if ($destinationLine !== '' || $dateRange($trip) !== null): ?>
    <div class="cover-subline"><?= e($destinationLine) ?><?= $destinationLine !== '' && $dateRange($trip) !== null ? ' • ' : '' ?><?= e((string) $dateRange($trip)) ?></div>
  <?php endif; ?>
  <?php if (!empty($trip['primary_quest'])): ?>
    <div class="cover-quest">"<?= e($trip['primary_quest']) ?>"</div>
  <?php elseif (!empty($trip['dream_dive'])): ?>
    <div class="cover-quest">"<?= e($trip['dream_dive']) ?>"</div>
  <?php endif; ?>
  <div class="cover-stats">
    <div class="stat"><div class="value"><?= (int) $stats['totalDives'] ?></div><div class="label">Dives</div></div>
    <div class="stat"><div class="value"><?= (int) $stats['uniqueDiveSites'] ?></div><div class="label">Sites</div></div>
    <div class="stat"><div class="value"><?= (int) $stats['totalSpecies'] ?></div><div class="label">Species</div></div>
  </div>
  <?php if (!empty($diverName)): ?><div class="cover-diver"><?= e($diverName) ?></div><?php endif; ?>
</section>

<div class="album">

  <section class="album-section">
    <div class="section-number">02 — Expedition Summary</div>
    <h2>The Record</h2>

    <?php
    $hasNarrative = !empty($trip['trip_reason']) || !empty($trip['dream_dive']) || !empty($trip['primary_quest']);
    ?>
    <?php if ($hasNarrative): ?>
      <?php if (!empty($trip['trip_reason'])): ?>
        <p class="album-prose"><span class="prose-label">Why this trip</span><?= nl2br(e($trip['trip_reason'])) ?></p>
      <?php endif; ?>
      <?php if (!empty($trip['dream_dive'])): ?>
        <p class="album-prose"><span class="prose-label">The dream dive</span><?= nl2br(e($trip['dream_dive'])) ?></p>
      <?php endif; ?>
      <?php if (!empty($trip['primary_quest'])): ?>
        <p class="album-prose"><span class="prose-label">Primary quest</span><?= nl2br(e($trip['primary_quest'])) ?></p>
      <?php endif; ?>
    <?php else: ?>
      <p class="album-empty">No expedition narrative recorded yet.</p>
    <?php endif; ?>

    <?php if ($stats['totalDives'] > 0): ?>
      <div class="album-stat-strip">
        <div class="stat"><div class="value"><?= (int) $stats['totalDives'] ?></div><div class="label">Dives</div></div>
        <div class="stat"><div class="value"><?= e($fmtBottomTime((int) $stats['totalBottomTimeMinutes'])) ?></div><div class="label">Bottom time</div></div>
        <div class="stat"><div class="value"><?= (int) $stats['uniqueDiveSites'] ?></div><div class="label">Dive sites</div></div>
        <div class="stat"><div class="value"><?= (int) $stats['totalSpecies'] ?></div><div class="label">Species</div></div>
        <?php if ($stats['newSpecies'] > 0): ?>
          <div class="stat"><div class="value"><?= (int) $stats['newSpecies'] ?></div><div class="label">New species</div></div>
        <?php endif; ?>
        <?php if ($stats['mediaCount'] > 0): ?>
          <div class="stat"><div class="value"><?= (int) $stats['mediaCount'] ?></div><div class="label">Media</div></div>
        <?php endif; ?>
        <?php if ($maxDepthDisplay !== null): ?>
          <div class="stat"><div class="value"><?= e($maxDepthDisplay) ?></div><div class="label">Max depth</div></div>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <p class="album-empty">No dives logged on this expedition yet — the record begins once the diving does.</p>
    <?php endif; ?>
  </section>

  <?php
  $hasDestinationDecision = !empty($destination['options']) || !empty($trip['destination_selection_notes']) || !empty($trip['alternative_destination']) || !empty($trip['best_time_to_visit']);
  ?>
  <?php if ($hasDestinationDecision): ?>
  <section class="album-section">
    <div class="section-number">03/04 — The Destination</div>
    <h2>Why This Destination</h2>
    <?php if (!empty($trip['best_time_to_visit'])): ?><p class="album-prose"><span class="prose-label">Best time to visit</span><?= e($trip['best_time_to_visit']) ?></p><?php endif; ?>
    <?php if (!empty($trip['alternative_destination'])): ?><p class="album-prose"><span class="prose-label">Also considered</span><?= e($trip['alternative_destination']) ?></p><?php endif; ?>
    <?php if (!empty($trip['destination_selection_notes'])): ?><p class="album-prose"><span class="prose-label">Why it won</span><?= nl2br(e($trip['destination_selection_notes'])) ?></p><?php endif; ?>

    <?php if (!empty($destination['options'])): ?>
      <div class="destination-options">
        <?php foreach ($destination['options'] as $opt): ?>
          <div class="destination-option<?= $opt['is_selected'] ? ' is-selected' : '' ?>">
            <h4><?= e($opt['name']) ?><?= $opt['is_selected'] ? ' ✓' : '' ?></h4>
            <?php foreach (\DivingOS\Modules\Trips\TripDestinationService::RATING_FIELDS as $field): ?>
              <?php if ($opt[$field] !== null): ?>
                <div class="rating-row"><span><?= e(ucwords(str_replace(['_rating', '_'], ['', ' '], $field))) ?></span><span class="value"><?= (int) $opt[$field] ?>/10</span></div>
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if (!empty($planning['events']) || !empty($planning['sectionProgress'])): ?>
  <section class="album-section">
    <div class="section-number">05 — Planning the Journey</div>
    <h2>The Road to the Water</h2>
    <?php if (!empty($planning['events'])): ?>
      <ul class="timeline">
        <?php foreach ($planning['events'] as $event): ?>
          <li><span class="timeline-date"><?= e(substr($event['completed_at'], 0, 10)) ?> — <?= e($event['section']) ?></span><?= e($event['item_text']) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <p class="album-empty">The planning timeline fills in as checklist items are completed.</p>
    <?php endif; ?>
    <?php if (!empty($planning['sectionProgress'])): ?>
      <div style="margin-top:var(--space-3);">
        <?php foreach ($planning['sectionProgress'] as $sp): ?>
          <div class="section-progress-row"><span><?= e($sp['section']) ?></span><span class="value"><?= (int) $sp['done'] ?> / <?= (int) $sp['total'] ?></span></div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if ($budgetReport['budget']['total_planned'] > 0 || $budgetReport['budget']['total_actual'] > 0): ?>
  <section class="album-section">
    <div class="section-number">06 — Budget &amp; Funding</div>
    <h2>Funding the Expedition</h2>
    <div class="album-stat-strip">
      <div class="stat"><div class="value"><?= number_format($budgetReport['budget']['total_planned'], 0) ?></div><div class="label">Planned</div></div>
      <div class="stat"><div class="value"><?= number_format($budgetReport['budget']['total_actual'], 0) ?></div><div class="label">Actual</div></div>
      <div class="stat"><div class="value"><?= number_format($budgetReport['savings']['percent_funded'], 0) ?>%</div><div class="label">Funded</div></div>
    </div>
    <div class="table-scroll" style="margin-top:var(--space-3);">
      <table>
        <thead><tr><th>Category</th><th>Planned</th><th>Actual</th><th>Difference</th></tr></thead>
        <tbody>
          <?php foreach ($budgetReport['budget']['rows'] as $row): ?>
            <?php if ($row['planned'] == 0 && $row['actual'] == 0) continue; ?>
            <tr>
              <td><?= e($row['category']) ?></td>
              <td><?= number_format($row['planned'], 2) ?></td>
              <td><?= number_format($row['actual'], 2) ?></td>
              <td><?= number_format($row['difference'], 2) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="row" style="gap:6px;margin-top:var(--space-2);">
      <?php foreach ($budgetReport['savings']['milestones'] as $m): ?>
        <span class="badge badge-<?= $m['reached'] ? 'active' : 'planned' ?>"><?= (int) $m['percent'] ?>% funded</span>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($stats['totalDives'] > 0): ?>
  <section class="album-section">
    <div class="section-number">07 — The Diving</div>
    <h2>Diving Summary</h2>
    <div class="album-stat-strip">
      <div class="stat"><div class="value"><?= (int) $stats['totalDives'] ?></div><div class="label">Total dives</div></div>
      <div class="stat"><div class="value"><?= e($fmtBottomTime((int) $stats['totalBottomTimeMinutes'])) ?></div><div class="label">Bottom time</div></div>
      <div class="stat"><div class="value"><?= (int) $stats['uniqueDiveSites'] ?></div><div class="label">Dive sites</div></div>
      <?php if ($maxDepthDisplay !== null): ?>
        <div class="stat"><div class="value"><?= e($maxDepthDisplay) ?></div><div class="label">Max depth</div></div>
      <?php endif; ?>
      <?php if ($stats['averageDepth'] !== null): ?>
        <div class="stat"><div class="value"><?= round(Units::depthToDisplay($stats['averageDepth'], $system), 1) . $depthLabel ?></div><div class="label">Avg depth</div></div>
      <?php endif; ?>
      <div class="stat"><div class="value"><?= (int) $stats['totalSpecies'] ?></div><div class="label">Species</div></div>
    </div>

    <?php if (count($diveSiteAtlas) > 1): ?>
      <div class="album-bar-chart">
        <?php
        $maxSiteDives = max(array_column($diveSiteAtlas, 'trip_dive_count'));
        ?>
        <?php foreach ($diveSiteAtlas as $siteFreq): ?>
          <div class="bar-row">
            <span class="bar-label"><?= e($siteFreq['name']) ?></span>
            <span class="bar-track"><span class="bar-fill" style="width:<?= $maxSiteDives > 0 ? round((int) $siteFreq['trip_dive_count'] / $maxSiteDives * 100) : 0 ?>%;"></span></span>
            <span class="bar-value"><?= (int) $siteFreq['trip_dive_count'] ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if (!empty($diveSiteAtlas)): ?>
  <section class="album-section">
    <div class="section-number">08 — Dive Site Atlas</div>
    <h2>Where the Expedition Went</h2>
    <?php foreach ($diveSiteAtlas as $site): ?>
      <div class="site-card">
        <h3><a href="<?= e(app_url('dive-sites/' . $site['id'])) ?>"><?= e($site['name']) ?></a></h3>
        <div class="site-meta">
          <?= e(trim(implode(', ', array_filter([$site['region'] ?? null, $site['country'] ?? null])))) ?>
          <?php if (!empty($site['site_type'])): ?> • <?= e($site['site_type']) ?><?php endif; ?>
          <?php if (!empty($site['water_body_type'])): ?> • <?= e($site['water_body_type']) ?><?php endif; ?>
        </div>
        <div class="chip-list">
          <span class="chip"><?= (int) $site['trip_dive_count'] ?> dive<?= (int) $site['trip_dive_count'] === 1 ? '' : 's' ?> here</span>
          <?php if ($site['trip_max_depth_m'] !== null): ?><span class="chip">to <?= round(Units::depthToDisplay((float) $site['trip_max_depth_m'], $system), 1) . $depthLabel ?></span><?php endif; ?>
          <?php if ($site['first_dived'] === $site['last_dived']): ?>
            <span class="chip"><?= e($site['first_dived']) ?></span>
          <?php else: ?>
            <span class="chip"><?= e($site['first_dived']) ?> – <?= e($site['last_dived']) ?></span>
          <?php endif; ?>
        </div>
        <?php if (!empty($site['speciesSeen'])): ?>
          <div class="chip-list">
            <?php foreach ($site['speciesSeen'] as $name): ?><span class="chip chip-accent"><?= e($name) ?></span><?php endforeach; ?>
          </div>
        <?php endif; ?>
        <?php if (!empty($site['description'])): ?><p class="site-notes"><?= nl2br(e($site['description'])) ?></p><?php endif; ?>

        <?php $r = $site['research']; ?>
        <?php if ($r !== null): ?>
          <?php
          $fieldNotes = array_filter([
              !empty($r['site_history']) ? $r['site_history'] : null,
              !empty($r['wreck_background']) ? $r['wreck_background'] : null,
              !empty($r['interesting_facts']) ? 'Fact: ' . $r['interesting_facts'] : null,
          ]);
          ?>
          <?php if (!empty($fieldNotes) || !empty($r['conservation_status']) || !empty($r['personal_interest_reason'])): ?>
            <div class="field-notes">
              <span class="prose-label">Field notes</span>
              <?php foreach ($fieldNotes as $note): ?><p style="margin:4px 0;"><?= nl2br(e($note)) ?></p><?php endforeach; ?>
              <?php if (!empty($r['conservation_status'])): ?><p style="margin:4px 0;">Conservation: <?= e($r['conservation_status']) ?><?= $r['marine_protected_area'] ? ' (Marine Protected Area)' : '' ?></p><?php endif; ?>
              <?php if (!empty($r['personal_interest_reason'])): ?><p style="margin:4px 0;font-style:italic;">"<?= e($r['personal_interest_reason']) ?>"</p><?php endif; ?>
            </div>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>

  <?php if (!empty($marineLife['cards'])): ?>
  <section class="album-section">
    <div class="section-number">09 — Marine Life Journal</div>
    <h2>What the Expedition Found</h2>
    <div class="album-stat-strip">
      <div class="stat"><div class="value"><?= (int) $stats['totalSpecies'] ?></div><div class="label">Species</div></div>
      <?php if ($stats['newSpecies'] > 0): ?>
        <div class="stat"><div class="value"><?= (int) $stats['newSpecies'] ?></div><div class="label">New to collection</div></div>
      <?php endif; ?>
      <?php if ($marineLife['rareEncounters'] > 0): ?>
        <div class="stat"><div class="value"><?= (int) $marineLife['rareEncounters'] ?></div><div class="label">Rare encounters</div></div>
      <?php endif; ?>
      <?php if ($marineLife['targetSpeciesCompleted'] > 0): ?>
        <div class="stat"><div class="value"><?= (int) $marineLife['targetSpeciesCompleted'] ?></div><div class="label">Target species</div></div>
      <?php endif; ?>
    </div>
    <div class="species-grid">
      <?php foreach ($marineLife['cards'] as $card): ?>
        <div class="species-card">
          <?php if ($card['photo_media_id'] !== null): ?>
            <img class="species-photo" src="<?= e(app_url('media/' . $card['photo_media_id'] . '/file')) ?>" alt="<?= e($card['common_name']) ?>">
          <?php else: ?>
            <div class="species-photo-placeholder">🐠</div>
          <?php endif; ?>
          <div class="species-body">
            <h4><a href="<?= e(app_url('species/' . $card['id'])) ?>" style="color:inherit;"><?= e($card['common_name']) ?></a></h4>
            <?php if (!empty($card['scientific_name'])): ?><div class="species-sci"><?= e($card['scientific_name']) ?></div><?php endif; ?>
            <div class="species-badges">
              <?php if ($card['is_new']): ?><span class="species-badge new">New</span><?php endif; ?>
              <?php if ($card['is_rare']): ?><span class="species-badge rare">Rare</span><?php endif; ?>
              <?php if ($card['is_target']): ?><span class="species-badge target">Target</span><?php endif; ?>
            </div>
            <div class="species-count"><?= (int) $card['trip_encounter_count'] ?> encounter<?= (int) $card['trip_encounter_count'] === 1 ? '' : 's' ?> this trip</div>
            <?php if (!empty($card['notes'])): ?><div class="species-notes"><?= e($card['notes']) ?></div><?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if (!empty($trip['primary_quest']) || $quest['total'] > 0): ?>
  <section class="album-section">
    <div class="section-number">10 — The Quest</div>
    <h2>Quest Log</h2>
    <div class="quest-card">
      <?php if (!empty($trip['primary_quest'])): ?>
        <p class="quest-primary">"<?= e($trip['primary_quest']) ?>"</p>
      <?php endif; ?>
      <?php if ($quest['total'] > 0): ?>
        <ul class="quest-objectives">
          <?php foreach ($quest['objectives'] as $obj): ?>
            <li class="<?= $obj['is_done'] ? 'done' : '' ?>"><span class="quest-check"><?= $obj['is_done'] ? '✓' : '✗' ?></span><?= e($obj['item_text']) ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <div class="quest-rewards">
        <?php if ($quest['rewards']['dives'] > 0): ?><span class="reward">+<?= (int) $quest['rewards']['dives'] ?> Dives</span><?php endif; ?>
        <?php if ($quest['rewards']['newSites'] > 0): ?><span class="reward">+<?= (int) $quest['rewards']['newSites'] ?> Sites</span><?php endif; ?>
        <?php if ($quest['rewards']['newSpecies'] > 0): ?><span class="reward">+<?= (int) $quest['rewards']['newSpecies'] ?> New Species</span><?php endif; ?>
        <?php if ($quest['rewards']['bucketListCompleted'] > 0): ?><span class="reward">+<?= (int) $quest['rewards']['bucketListCompleted'] ?> Bucket List Goal<?= $quest['rewards']['bucketListCompleted'] === 1 ? '' : 's' ?></span><?php endif; ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <?php if (!empty($journey['notes']) || !empty($journey['diveDates'])): ?>
  <section class="album-section">
    <div class="section-number">11 — The Journey</div>
    <h2>Beyond the Water</h2>
    <?php if ($journey['startDate'] !== null || $journey['endDate'] !== null): ?>
      <div class="journey-bookends">
        <span><?= e((string) $journey['startDate']) ?: 'Departure —' ?></span>
        <span><?= e((string) $journey['endDate']) ?: '— Return' ?></span>
      </div>
    <?php endif; ?>
    <?php if (!empty($journey['diveDates'])): ?>
      <div class="journey-dive-dates">
        <?php foreach ($journey['diveDates'] as $d): ?><span class="dot"><?= e($d) ?></span><?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php foreach ($journey['notes'] as $label => $text): ?>
      <p class="album-prose"><span class="prose-label"><?= e($label) ?></span><?= nl2br(e($text)) ?></p>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>

  <?php if (!empty($dives)): ?>
  <section class="album-section">
    <div class="section-number">12 — The Dive Log</div>
    <h2>Every Dive</h2>
    <?php
    $diveMetaFields = [
        'access_type' => 'Access', 'entry_method' => 'Entry', 'dive_type' => 'Type',
        'buddy' => 'Buddy', 'dive_master' => 'Dive Master',
        'current' => 'Current', 'swell' => 'Swell', 'surface_conditions' => 'Surface', 'weather' => 'Weather', 'tide' => 'Tide',
        'gas_type' => 'Gas',
    ];
    ?>
    <?php foreach ($dives as $dive): ?>
      <div class="dive-card">
        <div class="dive-card-header">
          <div>
            <div class="dive-number">DIVE <?= e((string) ($dive['dive_number'] ?? $dive['id'])) ?> — <?= e($dive['dive_date']) ?></div>
            <h3><?php if (!empty($dive['dive_site_id'])): ?><a href="<?= e(app_url('dive-sites/' . $dive['dive_site_id'])) ?>"><?= e($dive['dive_site_name']) ?></a><?php else: ?><?= e($dive['dive_site_name']) ?><?php endif; ?></h3>
          </div>
          <div class="dive-headline-stats">
            <?php if ($dive['max_depth_display'] !== null): ?>
              <div><div class="value"><?= round($dive['max_depth_display'], 1) . $dive['depth_label'] ?></div><div class="label">Depth</div></div>
            <?php endif; ?>
            <?php if (!empty($dive['duration_minutes'])): ?>
              <div><div class="value"><?= (int) $dive['duration_minutes'] ?>m</div><div class="label">Duration</div></div>
            <?php endif; ?>
          </div>
        </div>

        <div class="dive-meta-grid">
          <?php foreach ($diveMetaFields as $field => $label): ?>
            <?php if (!empty($dive[$field])): ?>
              <div><span class="meta-label"><?= e($label) ?></span><span class="meta-value" style="font-family:var(--font-sans);"><?= e((string) $dive[$field]) ?></span></div>
            <?php endif; ?>
          <?php endforeach; ?>
          <?php if ($dive['water_temp_display'] !== null): ?><div><span class="meta-label">Water temp</span><span class="meta-value"><?= round($dive['water_temp_display'], 1) . $dive['temp_label'] ?></span></div><?php endif; ?>
          <?php if ($dive['visibility_display'] !== null): ?><div><span class="meta-label">Visibility</span><span class="meta-value"><?= round($dive['visibility_display'], 1) . $dive['depth_label'] ?></span></div><?php endif; ?>
          <?php if ($dive['sac_lpm'] !== null): ?><div><span class="meta-label">SAC/RMV</span><span class="meta-value"><?= $dive['sac_lpm'] ?> L/min</span></div><?php endif; ?>
          <?php if (!empty($dive['moon'])): ?><div><span class="meta-label">Moon</span><span class="meta-value" style="font-family:var(--font-sans);"><?= e($dive['moon']['phase']) ?></span></div><?php endif; ?>
        </div>

        <?php if (!empty($dive['speciesSeen'])): ?>
          <div class="chip-list">
            <?php foreach ($dive['speciesSeen'] as $sp): ?><span class="chip chip-accent"><?= e($sp['common_name']) ?></span><?php endforeach; ?>
          </div>
        <?php endif; ?>
        <?php if (!empty($dive['equipmentUsed'])): ?>
          <div class="chip-list">
            <?php foreach ($dive['equipmentUsed'] as $eq): ?><span class="chip"><?= e(trim(($eq['manufacturer'] ?? '') . ' ' . ($eq['model'] ?? '') . ' (' . $eq['equipment_type'] . ')')) ?></span><?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if (!empty($dive['notes'])): ?>
          <p class="dive-story">"<?= nl2br(e($dive['notes'])) ?>"</p>
        <?php endif; ?>

        <?php if (!empty($dive['signatures'])): ?>
          <div class="dive-signatures">
            <?php foreach ($dive['signatures'] as $role => $sig): ?>
              <div class="dive-signature">
                <?php if (!empty($sig['image_media_id'])): ?>
                  <img src="<?= e(app_url('media/' . $sig['image_media_id'] . '/file')) ?>" alt="<?= e($sig['signer_name']) ?> signature">
                <?php endif; ?>
                <div class="sig-name"><?= e($sig['signer_name']) ?> — <?= $role === 'buddy' ? 'Buddy' : 'Dive Master' ?></div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if (!empty($dive['media'])): ?>
          <div class="dive-media-strip">
            <?php foreach ($dive['media'] as $m): ?>
              <?php if (str_starts_with($m['mime_type'], 'image/')): ?>
                <img src="<?= e(app_url('media/' . $m['id'] . '/file')) ?>" alt="">
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>

  <?php if (!empty($loadout['usedOnDives']) || $loadout['gearChecklistTotal'] > 0): ?>
  <section class="album-section">
    <div class="section-number">13 — Expedition Loadout</div>
    <h2>What Came Along</h2>
    <?php if (!empty($loadout['usedOnDives'])): ?>
      <div class="loadout-grid">
        <?php foreach ($loadout['usedOnDives'] as $eq): ?>
          <div class="loadout-item">
            <div class="loadout-type"><?= e($eq['equipment_type']) ?></div>
            <a class="loadout-name" href="<?= e(app_url('equipment/' . $eq['id'])) ?>"><?= e(trim(($eq['manufacturer'] ?? '') . ' ' . ($eq['model'] ?? ''))) ?: e($eq['equipment_type']) ?></a>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <p class="album-empty">No equipment was logged against a specific dive on this trip.</p>
    <?php endif; ?>
    <?php if ($loadout['gearChecklistTotal'] > 0): ?>
      <div class="chip-list">
        <?php if ($loadout['gearChecklistCounts']['owned'] > 0): ?><span class="chip"><?= $loadout['gearChecklistCounts']['owned'] ?> owned</span><?php endif; ?>
        <?php if ($loadout['gearChecklistCounts']['rent'] > 0): ?><span class="chip"><?= $loadout['gearChecklistCounts']['rent'] ?> rented</span><?php endif; ?>
        <?php if ($loadout['gearChecklistCounts']['purchase'] > 0): ?><span class="chip"><?= $loadout['gearChecklistCounts']['purchase'] ?> purchased</span><?php endif; ?>
      </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if ($conditions['hasData']): ?>
  <section class="album-section">
    <div class="section-number">14 — Expedition Conditions</div>
    <h2>How the Ocean Behaved</h2>
    <div class="album-stat-strip">
      <?php $tempLabel = Units::tempLabel($system); ?>
      <?php if ($conditions['avgWaterTemp'] !== null): ?><div class="stat"><div class="value"><?= $conditions['avgWaterTemp'] . $tempLabel ?></div><div class="label">Avg water temp</div></div><?php endif; ?>
      <?php if ($conditions['avgAirTemp'] !== null): ?><div class="stat"><div class="value"><?= $conditions['avgAirTemp'] . $tempLabel ?></div><div class="label">Avg air temp</div></div><?php endif; ?>
      <?php if ($conditions['avgVisibility'] !== null): ?><div class="stat"><div class="value"><?= $conditions['avgVisibility'] . $depthLabel ?></div><div class="label">Avg visibility</div></div><?php endif; ?>
    </div>
    <div class="chip-list">
      <?php foreach (['currents' => 'Current', 'swells' => 'Swell', 'weather' => 'Weather', 'tides' => 'Tide'] as $key => $label): ?>
        <?php foreach ($conditions[$key] as $val): ?><span class="chip"><?= e($label) ?>: <?= e($val) ?></span><?php endforeach; ?>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if (!empty($gallery['tripPhotos']) || !empty($gallery['byDive'])): ?>
  <section class="album-section">
    <div class="section-number">15 — Memories &amp; Media</div>
    <h2>What Was Captured</h2>
    <?php if (!empty($gallery['tripPhotos'])): ?>
      <div class="gallery-grid">
        <?php foreach ($gallery['tripPhotos'] as $m): ?><img src="<?= e(app_url('media/' . $m['id'] . '/file')) ?>" alt=""><?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php foreach ($gallery['byDive'] as $group): ?>
      <div class="gallery-group-label">DIVE <?= e((string) ($group['dive_number'] ?? $group['dive_id'])) ?> — <?= e($group['dive_date']) ?></div>
      <div class="gallery-grid">
        <?php foreach ($group['photos'] as $m): ?><img src="<?= e(app_url('media/' . $m['id'] . '/file')) ?>" alt=""><?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>

  <?php
  $hasSafety = $safety['danActive'] !== null || $safety['hasTravelInsurance'] || $safety['passportValid'] !== null
      || $safety['visaRequired'] !== null || $safety['emergencyFundAvailable'] || !empty($safety['certificationCounts']);
  ?>
  <?php if ($hasSafety): ?>
  <section class="album-section">
    <div class="section-number">16 — Safety &amp; Preparation</div>
    <h2>Ready for the Water</h2>

    <form method="get" class="privacy-toggles screen-only">
      <span>Show on this view:</span>
      <label><input type="checkbox" name="show_insurance" value="1" onchange="this.form.submit()" <?= $safety['privacy']['showInsuranceDetails'] ? 'checked' : '' ?>> Insurance details</label>
      <label><input type="checkbox" name="show_emergency" value="1" onchange="this.form.submit()" <?= $safety['privacy']['showEmergencyDetails'] ? 'checked' : '' ?>> Emergency fund amount</label>
      <label><input type="checkbox" name="show_docs" value="1" onchange="this.form.submit()" <?= $safety['privacy']['showTravelDocumentDetails'] ? 'checked' : '' ?>> Travel document dates</label>
    </form>

    <div class="safety-grid">
      <?php if ($safety['danActive'] !== null): ?><div class="safety-item"><span class="safety-label">DAN</span><?= $safety['danActive'] ? 'Active' . (!empty($safety['danCoverageType']) ? ' — ' . e($safety['danCoverageType']) : '') : 'Not active' ?></div><?php endif; ?>
      <?php if ($safety['hasTravelInsurance']): ?>
        <div class="safety-item">
          <span class="safety-label">Travel insurance</span>Insured
          <?php if ($safety['insuranceProvider'] !== null): ?><br><small><?= e($safety['insuranceProvider']) ?><?= !empty($safety['insurancePolicyNumber']) ? ' — #' . e($safety['insurancePolicyNumber']) : '' ?><?= !empty($safety['insuranceCoverageDates']) ? ' (' . e($safety['insuranceCoverageDates']) . ')' : '' ?></small><?php endif; ?>
        </div>
      <?php endif; ?>
      <?php if ($safety['passportValid'] !== null): ?>
        <div class="safety-item"><span class="safety-label">Passport</span><?= $safety['passportValid'] ? 'Valid' : 'Needs attention' ?><?= !empty($safety['passportExpiry']) ? ' (exp. ' . e($safety['passportExpiry']) . ')' : '' ?></div>
      <?php endif; ?>
      <?php if ($safety['visaRequired'] !== null): ?>
        <div class="safety-item"><span class="safety-label">Visa</span><?= $safety['visaRequired'] ? e($safety['visaStatus'] ?: 'Required') : 'Not required' ?><?= !empty($safety['visaDeadline']) ? ' (by ' . e($safety['visaDeadline']) . ')' : '' ?></div>
      <?php endif; ?>
      <?php if ($safety['emergencyFundAvailable']): ?>
        <div class="safety-item"><span class="safety-label">Emergency fund</span><?= $safety['emergencyFundAmount'] !== null ? number_format((float) $safety['emergencyFundAmount'], 2) : 'Available' ?><?= !empty($safety['backupPaymentMethod']) ? '<br><small>' . e($safety['backupPaymentMethod']) . '</small>' : '' ?></div>
      <?php endif; ?>
      <?php foreach ($safety['certificationCounts'] as $label => $count): ?>
        <div class="safety-item"><span class="safety-label">Certifications</span><?= (int) $count ?> <?= e($label) ?></div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php
  $hasDebrief = !empty($debrief['bestDive']) || !empty($debrief['worstChallenge']) || !empty($debrief['lessonsLearned']) || $debrief['finalRating'] !== null;
  ?>
  <?php if ($hasDebrief): ?>
  <section class="album-section">
    <div class="section-number">17 — Expedition Debrief</div>
    <h2>Looking Back</h2>
    <?php if ($debrief['finalRating'] !== null): ?>
      <div class="debrief-rating"><?= str_repeat('★', $debrief['finalRating']) . str_repeat('☆', 5 - $debrief['finalRating']) ?></div>
    <?php endif; ?>
    <?php if ($debrief['wouldReturn'] !== null): ?><p class="album-prose"><?= $debrief['wouldReturn'] ? 'Would return.' : 'Would not return.' ?></p><?php endif; ?>
    <?php if (!empty($debrief['bestDive'])): ?><p class="album-prose"><span class="prose-label">Best dive</span><?= nl2br(e($debrief['bestDive'])) ?></p><?php endif; ?>
    <?php if (!empty($debrief['worstChallenge'])): ?><p class="album-prose"><span class="prose-label">Biggest challenge</span><?= nl2br(e($debrief['worstChallenge'])) ?></p><?php endif; ?>
    <?php if (!empty($debrief['lessonsLearned'])): ?><p class="album-prose"><span class="prose-label">Lessons learned</span><?= nl2br(e($debrief['lessonsLearned'])) ?></p><?php endif; ?>
    <div class="album-stat-strip">
      <div class="stat"><div class="value"><?= (int) $debrief['divesCompleted'] ?></div><div class="label">Dives completed</div></div>
      <div class="stat"><div class="value"><?= (int) $debrief['sitesVisited'] ?></div><div class="label">Sites visited</div></div>
      <div class="stat"><div class="value"><?= (int) $debrief['speciesEncountered'] ?></div><div class="label">Species encountered</div></div>
      <?php if ($debrief['checklistTotal'] > 0): ?><div class="stat"><div class="value"><?= (int) $debrief['checklistDone'] ?>/<?= (int) $debrief['checklistTotal'] ?></div><div class="label">Checklist complete</div></div><?php endif; ?>
      <div class="stat"><div class="value"><?= number_format($debrief['budgetDifference'], 2) ?></div><div class="label">Budget vs. actual</div></div>
    </div>
  </section>
  <?php endif; ?>

  <p class="album-more-soon">— End of expedition record —</p>

</div>

<section class="next-horizon">
  <div class="eyebrow">The expedition is over</div>
  <h2>But the ocean remains.</h2>
  <?php if ($nextHorizon !== null): ?>
    <p class="horizon-sub">Next destination<?= !empty($nextHorizon['destination']) ? ': ' . e($nextHorizon['destination']) : '' ?><?= !empty($nextHorizon['start_date']) ? ' — ' . e($nextHorizon['start_date']) : '' ?></p>
    <a class="horizon-link" href="<?= e(app_url('trips/' . $nextHorizon['id'])) ?>"><?= e($nextHorizon['name']) ?> &rarr;</a>
  <?php else: ?>
    <p class="horizon-sub">The next quest hasn't been planned yet.</p>
    <a class="horizon-link" href="<?= e(app_url('trips/create')) ?>">Plan the next one &rarr;</a>
  <?php endif; ?>
</section>
