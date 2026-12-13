<?php

declare(strict_types=1);

namespace DivingOS\Modules\Species;

use DivingOS\Core\Database\Connection;

/**
 * Per-account species tracking: the four-tier collection status, personal
 * notes, and catalogue statistics. `is_wanted` is the only genuinely stored
 * user-intent fact (species_tracking) — everything else here is computed
 * from species_encounters, same "compute, don't store" principle as
 * SAC/RMV, moon phase, and equipment due-status.
 */
final class SpeciesTrackingService
{
    public const FREQUENTLY_SEEN_THRESHOLD = 5;

    /** @return array{label: string, badge: string} */
    public static function statusFor(int $encounterCount, bool $isWanted): array
    {
        if ($encounterCount >= self::FREQUENTLY_SEEN_THRESHOLD) {
            return ['label' => 'Frequently Seen', 'badge' => 'active'];
        }
        if ($encounterCount > 0) {
            return ['label' => 'Seen', 'badge' => 'active'];
        }
        if ($isWanted) {
            return ['label' => 'Wanted', 'badge' => 'planned'];
        }

        return ['label' => 'Not Seen', 'badge' => 'disabled'];
    }

    public static function getTracking(int $speciesId, int $accountId): ?array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM species_tracking WHERE species_id = ? AND account_id = ?');
        $stmt->execute([$speciesId, $accountId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public static function toggleWanted(int $speciesId, int $accountId): bool
    {
        if (!SpeciesService::isVisible(SpeciesService::find($speciesId, $accountId), $accountId)) {
            throw new \InvalidArgumentException('Species not found.');
        }

        $existing = self::getTracking($speciesId, $accountId);
        $newValue = $existing === null || !$existing['is_wanted'];

        self::upsert($speciesId, $accountId, ['is_wanted' => $newValue ? 1 : 0]);

        return $newValue;
    }

    /** Sets (rather than toggles) the wanted flag. */
    public static function setWanted(int $speciesId, int $accountId, bool $wanted): void
    {
        self::upsert($speciesId, $accountId, ['is_wanted' => $wanted ? 1 : 0]);
    }

    public static function updateNotes(int $speciesId, int $accountId, string $notes): void
    {
        if (!SpeciesService::isVisible(SpeciesService::find($speciesId, $accountId), $accountId)) {
            throw new \InvalidArgumentException('Species not found.');
        }

        self::upsert($speciesId, $accountId, ['notes' => trim($notes) !== '' ? trim($notes) : null]);
    }

    private static function upsert(int $speciesId, int $accountId, array $fields): void
    {
        $pdo = Connection::pdo();
        $existing = self::getTracking($speciesId, $accountId);

        if ($existing === null) {
            $defaults = ['is_wanted' => 0, 'notes' => null];
            $data = array_merge($defaults, $fields);
            $pdo->prepare('INSERT INTO species_tracking (account_id, species_id, is_wanted, notes, created_at) VALUES (?, ?, ?, ?, NOW())')
                ->execute([$accountId, $speciesId, $data['is_wanted'], $data['notes']]);
            return;
        }

        $assignments = implode(', ', array_map(static fn (string $c) => "`{$c}` = ?", array_keys($fields)));
        $pdo->prepare("UPDATE species_tracking SET {$assignments}, updated_at = NOW() WHERE species_id = ? AND account_id = ?")
            ->execute([...array_values($fields), $speciesId, $accountId]);
    }

    /** Aggregate status counts across the whole visible catalogue — index page summary strip. */
    public static function statusCounts(int $accountId): array
    {
        $counts = ['Not Seen' => 0, 'Wanted' => 0, 'Seen' => 0, 'Frequently Seen' => 0];
        foreach (SpeciesService::browseForAccount($accountId) as $species) {
            $tracking = self::getTracking((int) $species['id'], $accountId);
            $status = self::statusFor((int) $species['encounter_count'], (bool) ($tracking['is_wanted'] ?? false));
            $counts[$status['label']]++;
        }

        return $counts;
    }

    /** The full species statistics bundle (brief's stats list). */
    public static function speciesStats(int $accountId): array
    {
        $pdo = Connection::pdo();
        $catalogue = SpeciesService::browseForAccount($accountId);
        $totalCatalogue = count($catalogue);

        $seen = 0;
        $wanted = 0;
        $rare = [];
        $mostFrequent = [];
        foreach ($catalogue as $species) {
            $count = (int) $species['encounter_count'];
            $tracking = self::getTracking((int) $species['id'], $accountId);
            $isWanted = (bool) ($tracking['is_wanted'] ?? false);

            if ($count > 0) {
                $seen++;
                $mostFrequent[] = ['common_name' => $species['common_name'], 'id' => $species['id'], 'encounter_count' => $count];
                if ($count === 1) {
                    $rare[] = ['common_name' => $species['common_name'], 'id' => $species['id']];
                }
            } elseif ($isWanted) {
                $wanted++;
            }
        }
        usort($mostFrequent, static fn ($a, $b) => $b['encounter_count'] <=> $a['encounter_count']);

        $thisYear = date('Y');
        $newThisYearStmt = $pdo->prepare(
            "SELECT COUNT(DISTINCT se.species_id) FROM species_encounters se
             WHERE se.account_id = ? AND se.species_id IN (
                 SELECT species_id FROM species_encounters WHERE account_id = ? GROUP BY species_id HAVING MIN(encounter_date) >= ?
             )"
        );
        $newThisYearStmt->execute([$accountId, $accountId, "{$thisYear}-01-01"]);
        $newThisYear = (int) $newThisYearStmt->fetchColumn();

        $byCountry = $pdo->prepare(
            "SELECT ds.country, COUNT(DISTINCT se.species_id) AS species_count
             FROM species_encounters se
             JOIN dives d ON d.id = se.dive_id
             JOIN dive_sites ds ON ds.id = d.dive_site_id
             WHERE se.account_id = ? AND ds.country IS NOT NULL AND ds.country != ''
             GROUP BY ds.country ORDER BY species_count DESC"
        );
        $byCountry->execute([$accountId]);

        $bySite = $pdo->prepare(
            "SELECT ds.name AS site_name, COUNT(DISTINCT se.species_id) AS species_count
             FROM species_encounters se
             JOIN dives d ON d.id = se.dive_id
             JOIN dive_sites ds ON ds.id = d.dive_site_id
             WHERE se.account_id = ?
             GROUP BY ds.id, ds.name ORDER BY species_count DESC"
        );
        $bySite->execute([$accountId]);

        $byDiveType = $pdo->prepare(
            "SELECT d.dive_type, COUNT(DISTINCT se.species_id) AS species_count
             FROM species_encounters se
             JOIN dives d ON d.id = se.dive_id
             WHERE se.account_id = ? AND d.dive_type IS NOT NULL
             GROUP BY d.dive_type ORDER BY species_count DESC"
        );
        $byDiveType->execute([$accountId]);

        $byTrip = $pdo->prepare(
            "SELECT t.id AS trip_id, t.name AS trip_name, COUNT(DISTINCT se.species_id) AS species_count
             FROM species_encounters se
             JOIN dives d ON d.id = se.dive_id
             JOIN trips t ON t.id = d.trip_id
             WHERE se.account_id = ?
             GROUP BY t.id, t.name ORDER BY species_count DESC"
        );
        $byTrip->execute([$accountId]);

        return [
            'total_catalogue' => $totalCatalogue,
            'total_seen' => $seen,
            'total_wanted' => $wanted,
            'percent_complete' => $totalCatalogue > 0 ? round($seen / $totalCatalogue * 100, 1) : 0.0,
            'new_this_year' => $newThisYear,
            'most_frequent' => array_slice($mostFrequent, 0, 5),
            'rare' => $rare,
            'by_country' => $byCountry->fetchAll(),
            'by_dive_site' => $bySite->fetchAll(),
            'by_dive_type' => $byDiveType->fetchAll(),
            'by_trip' => $byTrip->fetchAll(),
        ];
    }
}
