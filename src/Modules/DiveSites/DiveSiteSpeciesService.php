<?php

declare(strict_types=1);

namespace DivingOS\Modules\DiveSites;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\Species\SpeciesService;

/**
 * Marine life known at a dive site ("what could I see here?") — a link from
 * a dive site to species in the catalogue. Separate from species_encounters,
 * which records what the diver actually saw.
 */
final class DiveSiteSpeciesService
{
    public const LIKELIHOODS = ['Common', 'Occasional', 'Rare', 'Seasonal'];

    /** Species at a site with this account's sightings (overall and at this site) and wanted flag. */
    public static function listForSite(int $siteId, int $accountId): array
    {
        $stmt = Connection::pdo()->prepare(
            "SELECT dss.id AS link_id, dss.likelihood, dss.notes AS link_notes,
                    s.id, s.common_name, s.scientific_name, s.category, s.account_id,
                    (SELECT COUNT(*) FROM species_encounters se WHERE se.species_id = s.id AND se.account_id = :acc1) AS encounter_count,
                    (SELECT COUNT(*) FROM species_encounters se
                       LEFT JOIN dives d ON d.id = se.dive_id
                      WHERE se.species_id = s.id AND se.account_id = :acc2
                        AND (se.dive_site_id = :site1 OR d.dive_site_id = :site2)) AS seen_here,
                    COALESCE((SELECT st.is_wanted FROM species_tracking st WHERE st.species_id = s.id AND st.account_id = :acc3), 0) AS is_wanted
               FROM dive_site_species dss
               JOIN species s ON s.id = dss.species_id AND (s.account_id IS NULL OR s.account_id = :acc4)
              WHERE dss.dive_site_id = :site3 AND dss.account_id = :acc5
              ORDER BY FIELD(COALESCE(dss.likelihood, ''), 'Common', 'Occasional', 'Seasonal', 'Rare', ''), s.common_name"
        );
        $stmt->execute([
            'acc1' => $accountId, 'acc2' => $accountId, 'acc3' => $accountId, 'acc4' => $accountId, 'acc5' => $accountId,
            'site1' => $siteId, 'site2' => $siteId, 'site3' => $siteId,
        ]);

        return $stmt->fetchAll();
    }

    /** Dive sites (of this account) where a species is listed. */
    public static function sitesForSpecies(int $speciesId, int $accountId): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT ds.id, ds.name, ds.country, ds.region, dss.likelihood
               FROM dive_site_species dss
               JOIN dive_sites ds ON ds.id = dss.dive_site_id AND ds.account_id = dss.account_id
              WHERE dss.species_id = ? AND dss.account_id = ?
              ORDER BY ds.name'
        );
        $stmt->execute([$speciesId, $accountId]);

        return $stmt->fetchAll();
    }

    /** Species visible to this account, for the "add species" picker. */
    public static function speciesOptions(int $accountId): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT id, common_name, scientific_name FROM species
              WHERE account_id IS NULL OR account_id = ?
              ORDER BY common_name'
        );
        $stmt->execute([$accountId]);

        return $stmt->fetchAll();
    }

    /**
     * Links a species to a site (updating the likelihood/note if already linked).
     *
     * @return bool true when a new link was made
     */
    public static function link(int $siteId, int $accountId, int $speciesId, ?string $likelihood = null, ?string $notes = null): bool
    {
        if (DiveSiteService::find($siteId, $accountId) === null || !SpeciesService::isVisible(SpeciesService::find($speciesId, $accountId), $accountId)) {
            throw new \InvalidArgumentException('That site or species was not found.');
        }
        $likelihood = in_array($likelihood, self::LIKELIHOODS, true) ? $likelihood : null;
        $notes = $notes !== null && trim($notes) !== '' ? mb_substr(trim($notes), 0, 255) : null;

        $pdo = Connection::pdo();
        $existing = $pdo->prepare('SELECT id FROM dive_site_species WHERE dive_site_id = ? AND species_id = ?');
        $existing->execute([$siteId, $speciesId]);
        $id = $existing->fetchColumn();

        if ($id !== false) {
            $pdo->prepare('UPDATE dive_site_species SET likelihood = COALESCE(?, likelihood), notes = COALESCE(?, notes) WHERE id = ?')
                ->execute([$likelihood, $notes, $id]);

            return false;
        }

        $pdo->prepare('INSERT INTO dive_site_species (account_id, dive_site_id, species_id, likelihood, notes, created_at) VALUES (?, ?, ?, ?, ?, NOW())')
            ->execute([$accountId, $siteId, $speciesId, $likelihood, $notes]);

        return true;
    }

    /**
     * Links a species by name: an existing catalogue/own species if the name
     * (or an alias / scientific name) matches, otherwise a new private species.
     *
     * @return array{species_id: int, created_species: bool, linked: bool}
     */
    public static function linkByName(int $siteId, int $accountId, int $userId, string $name, ?string $likelihood = null): array
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? $name);
        if ($name === '') {
            throw new \InvalidArgumentException('Enter a species name.');
        }

        $speciesId = self::findByName($name, $accountId);
        $created = false;
        if ($speciesId === null) {
            $species = SpeciesService::create($accountId, $userId, [
                'common_name' => mb_substr($name, 0, 150),
                'category' => self::guessCategory($name),
                'parent_species_id' => self::guessParent($name, $accountId),
            ]);
            $speciesId = (int) $species['id'];
            $created = true;
        }

        return ['species_id' => $speciesId, 'created_species' => $created, 'linked' => self::link($siteId, $accountId, $speciesId, $likelihood)];
    }

    public static function unlink(int $linkId, int $siteId, int $accountId): bool
    {
        $stmt = Connection::pdo()->prepare('DELETE FROM dive_site_species WHERE id = ? AND dive_site_id = ? AND account_id = ?');
        $stmt->execute([$linkId, $siteId, $accountId]);

        return $stmt->rowCount() > 0;
    }

    /** Case-insensitive match on common name, alias or scientific name; tolerates a plural "s". */
    public static function findByName(string $name, int $accountId): ?int
    {
        $pdo = Connection::pdo();
        $candidates = array_unique(array_filter([
            $name,
            preg_replace('/(?<=[a-z])es$/i', '', $name),
            preg_replace('/(?<=[a-z])s$/i', '', $name),
        ]));

        foreach ($candidates as $candidate) {
            // Own species first, then the official catalogue.
            $stmt = $pdo->prepare(
                'SELECT s.id FROM species s
                  WHERE (s.account_id IS NULL OR s.account_id = ?)
                    AND (LOWER(s.common_name) = LOWER(?) OR LOWER(s.scientific_name) = LOWER(?)
                         OR EXISTS (SELECT 1 FROM species_aliases sa WHERE sa.species_id = s.id AND LOWER(sa.common_name) = LOWER(?)))
                  ORDER BY s.account_id IS NULL, s.id
                  LIMIT 1'
            );
            $stmt->execute([$accountId, $candidate, $candidate, $candidate]);
            $id = $stmt->fetchColumn();
            if ($id !== false) {
                return (int) $id;
            }
        }

        return null;
    }

    public static function guessCategory(string $name): string
    {
        $n = strtolower($name);
        $rules = [
            'Shark' => ['shark'],
            'Ray' => ['ray', 'stingray', 'whipray', 'manta'],
            'Turtle' => ['turtle'],
            'Mammal' => ['dolphin', 'whale', 'dugong', 'seal'],
            'Cephalopod' => ['octopus', 'cuttlefish', 'squid', 'nautilus'],
            'Crustacean' => ['shrimp', 'crab', 'lobster', 'prawn', 'crayfish'],
            'Mollusc' => ['nudibranch', 'sea slug', 'cowrie', 'clam', 'snail', 'flatworm'],
            'Coral' => ['coral', 'anemone', 'sea fan', 'gorgonian', 'sea whip', 'sea pen', 'zoanthid', 'sea mat'],
            'Flora' => ['seaweed', 'algae', 'alga', 'seagrass', 'kelp', 'sea grass', 'mangrove'],
            'Other' => ['starfish', 'sea star', 'feather star', 'urchin', 'sea cucumber', 'sponge', 'jellyfish', 'worm', 'brittle star'],
        ];
        foreach ($rules as $category => $words) {
            foreach ($words as $word) {
                // Judge by how the name ends: "Coral rock-cod" is a fish, "Honeycomb moray" isn't a ray.
                if (preg_match('/(^|[\s-])' . preg_quote($word, '/') . '(e?s)?$/', $n)) {
                    return $category;
                }
            }
        }

        return 'Fish';
    }

    /** A matching group species ("… Nudibranch" → Nudibranch, "… Turtle" → Sea Turtle) to file the new species under. */
    public static function guessParent(string $name, int $accountId): ?int
    {
        $stmt = Connection::pdo()->prepare('SELECT id, common_name FROM species WHERE is_group = 1 AND (account_id IS NULL OR account_id = ?)');
        $stmt->execute([$accountId]);
        $n = strtolower($name);
        foreach ($stmt->fetchAll() as $group) {
            $g = strtolower((string) $group['common_name']);
            if ($n !== $g && str_ends_with($n, ' ' . $g)) {
                return (int) $group['id'];
            }
            if (str_ends_with($g, 'turtle') && str_ends_with($n, ' turtle')) {
                return (int) $group['id'];
            }
        }

        return null;
    }
}
