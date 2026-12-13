<?php

declare(strict_types=1);

namespace DivingOS\Modules\Species;

use DivingOS\Core\Database\Connection;
use PDO;

/**
 * Encounters (sightings) — split out from Stage 7's single SpeciesService
 * now that the module has grown (catalogue, tracking, goals). An encounter
 * can be linked to a dive (site is then implied through the dive, never
 * duplicated), tagged with a dive_site_id directly for a non-dive sighting,
 * or neither (just a date). Species referenced must be visible to the
 * account (global catalogue or the account's own) — never another
 * account's private entry.
 */
final class SpeciesEncounterService
{
    public static function listForSpecies(int $speciesId, int $accountId): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT se.*,
                    d.dive_number, d.dive_date AS dive_date_actual, d.dive_site_name AS dive_dive_site_name,
                    ds.name AS tagged_site_name
             FROM species_encounters se
             LEFT JOIN dives d ON d.id = se.dive_id
             LEFT JOIN dive_sites ds ON ds.id = se.dive_site_id
             WHERE se.species_id = ? AND se.account_id = ?
             ORDER BY se.encounter_date DESC, se.id DESC'
        );
        $stmt->execute([$speciesId, $accountId]);

        return $stmt->fetchAll();
    }

    public static function add(int $speciesId, int $accountId, array $input, ?int $diveId = null): array
    {
        if (!SpeciesService::isVisible(SpeciesService::find($speciesId, $accountId), $accountId)) {
            throw new \InvalidArgumentException('Species not found.');
        }

        $encounterDate = trim((string) ($input['encounter_date'] ?? ''));
        if ($encounterDate === '') {
            throw new \InvalidArgumentException('Encounter date is required.');
        }
        $notes = trim((string) ($input['notes'] ?? '')) ?: null;

        $siteId = null;
        if ($diveId === null && !empty($input['dive_site_id'])) {
            $site = Connection::pdo()->prepare('SELECT id FROM dive_sites WHERE id = ? AND account_id = ?');
            $site->execute([(int) $input['dive_site_id'], $accountId]);
            $siteId = $site->fetchColumn() ?: null;
        }

        $pdo = Connection::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO species_encounters (species_id, account_id, dive_id, dive_site_id, encounter_date, notes, created_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([$speciesId, $accountId, $diveId, $siteId, $encounterDate, $notes]);
        $id = (int) $pdo->lastInsertId();

        $find = $pdo->prepare('SELECT * FROM species_encounters WHERE id = ?');
        $find->execute([$id]);

        return $find->fetch();
    }

    public static function delete(int $encounterId, int $speciesId, int $accountId): bool
    {
        $stmt = Connection::pdo()->prepare('DELETE FROM species_encounters WHERE id = ? AND species_id = ? AND account_id = ?');
        $stmt->execute([$encounterId, $speciesId, $accountId]);

        return $stmt->rowCount() > 0;
    }

    /** Species already linked to a dive — used to pre-check the dive form's checklist. */
    public static function speciesIdsForDive(int $diveId): array
    {
        $stmt = Connection::pdo()->prepare('SELECT DISTINCT species_id FROM species_encounters WHERE dive_id = ?');
        $stmt->execute([$diveId]);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Full species rows linked to a dive — for the dive show page's "Species seen" section. */
    public static function speciesForDive(int $diveId, int $accountId): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT DISTINCT s.* FROM species_encounters se
             JOIN species s ON s.id = se.species_id
             WHERE se.dive_id = ? AND se.account_id = ?
             ORDER BY s.common_name ASC'
        );
        $stmt->execute([$diveId, $accountId]);

        return $stmt->fetchAll();
    }

    /** Dive-linked AND directly site-tagged encounter locations — brief §12's "Dive locations". */
    public static function diveLocationsForSpecies(int $speciesId, int $accountId): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT ds.id AS dive_site_id, ds.name AS dive_site_name
             FROM species_encounters se
             JOIN dives d ON d.id = se.dive_id
             JOIN dive_sites ds ON ds.id = d.dive_site_id
             WHERE se.species_id = ? AND se.account_id = ? AND se.dive_id IS NOT NULL
             UNION
             SELECT ds.id AS dive_site_id, ds.name AS dive_site_name
             FROM species_encounters se
             JOIN dive_sites ds ON ds.id = se.dive_site_id
             WHERE se.species_id = ? AND se.account_id = ? AND se.dive_id IS NULL AND se.dive_site_id IS NOT NULL'
        );
        $stmt->execute([$speciesId, $accountId, $speciesId, $accountId]);

        return $stmt->fetchAll();
    }

    /**
     * Replace-all-on-save, same as EquipmentService::syncDiveEquipment() —
     * only touches encounters already tied to this dive_id. Species must
     * be visible (global or own), not strictly owned — that's the point
     * of a shared catalogue.
     */
    public static function syncDiveSpecies(int $diveId, array $speciesIds, int $accountId, string $encounterDate): void
    {
        $pdo = Connection::pdo();
        $pdo->prepare('DELETE FROM species_encounters WHERE dive_id = ?')->execute([$diveId]);

        if ($speciesIds === []) {
            return;
        }

        $placeholders = implode(', ', array_fill(0, count($speciesIds), '?'));
        $stmt = $pdo->prepare("SELECT id FROM species WHERE (account_id IS NULL OR account_id = ?) AND id IN ({$placeholders})");
        $stmt->execute([$accountId, ...$speciesIds]);
        $validIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $insert = $pdo->prepare('INSERT INTO species_encounters (species_id, account_id, dive_id, encounter_date, created_at) VALUES (?, ?, ?, ?, NOW())');
        foreach ($validIds as $speciesId) {
            $insert->execute([$speciesId, $accountId, $diveId, $encounterDate]);
        }
    }
}
