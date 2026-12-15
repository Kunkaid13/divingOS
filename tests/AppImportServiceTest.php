<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\AppImport\AppExportService;
use DivingOS\Modules\AppImport\AppImportService;
use DivingOS\Modules\DiveLog\DiveService;
use DivingOS\Modules\DiveSites\DiveSiteService;
use PHPUnit\Framework\TestCase;

final class AppImportServiceTest extends TestCase
{
    private const ALL = ['dives', 'sites', 'trips', 'species', 'bucket', 'gear', 'certifications', 'goals'];

    private int $userId;
    private int $accountId;
    private string $sqlMode;

    protected function setUp(): void
    {
        $pdo = Connection::pdo();
        $this->sqlMode = (string) $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();
        $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
        $pdo->prepare('INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, NOW())')
            ->execute(['app-import-' . uniqid() . '@example.com', 'x', 'App Import Test']);
        $this->userId = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO accounts (name, owner_user_id, created_at) VALUES (?, ?, NOW())')->execute(['Test', $this->userId]);
        $this->accountId = (int) $pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        $pdo = Connection::pdo();
        foreach (['species_encounters', 'species_goals', 'goals', 'bucket_list_items', 'certifications', 'dives', 'trips', 'equipment', 'dive_sites', 'species', 'searchable_index', 'audit_log', 'media'] as $table) {
            $pdo->prepare("DELETE FROM {$table} WHERE account_id = ?")->execute([$this->accountId]);
        }
        foreach (glob(storage_path('imports/app/*')) ?: [] as $file) {
            if ((int) (json_decode((string) file_get_contents($file), true)['account_id'] ?? 0) === $this->accountId) {
                unlink($file);
            }
        }
        self::removeFolder(storage_path("media/{$this->accountId}"));
        $pdo->prepare('DELETE FROM accounts WHERE id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);
        $pdo->exec('SET SESSION sql_mode = ' . $pdo->quote($this->sqlMode));
    }

    private static function removeFolder(string $dir): void
    {
        foreach (glob($dir . '/*') ?: [] as $path) {
            is_dir($path) ? self::removeFolder($path) : unlink($path);
        }
        if (is_dir($dir)) {
            rmdir($dir);
        }
    }

    /** One of everything, linked together. */
    private static function data(): array
    {
        return [
            'dive_sites' => [['uuid' => 'site-0001', 'name' => 'Doodles Reef', 'latitude' => -26.8, 'longitude' => 32.9, 'country' => 'Mozambique', 'typical_depth_m' => 16, 'is_favourite' => true]],
            'species' => [
                ['uuid' => 'spec-0001', 'common_name' => 'Zztest grouper', 'category' => 'Fish', 'is_wanted' => 1, 'tracking_notes' => 'Look under ledges', 'aliases' => 'Zztest cod; Zztest rockcod'],
                ['uuid' => 'spec-0002', 'common_name' => 'Zztest potato grouper', 'category' => 'Fish', 'parent_species_uuid' => 'spec-0001'],
            ],
            'dive_site_species' => [['uuid' => 'link-0001', 'dive_site_uuid' => 'site-0001', 'species_uuid' => 'spec-0001', 'likelihood' => 'Common']],
            'equipment' => [['uuid' => 'gear-0001', 'equipment_type' => 'BCD', 'manufacturer' => 'Scubapro', 'model' => 'Hydros', 'status' => 'Active', 'purchase_price' => 12000.5]],
            'equipment_maintenance' => [['uuid' => 'serv-0001', 'equipment_uuid' => 'gear-0001', 'maintenance_type' => 'Service', 'service_date' => '2026-01-10', 'next_due_date' => '2027-01-10']],
            'trips' => [['uuid' => 'trip-0001', 'name' => 'Ponta', 'start_date' => '2026-12-18', 'end_date' => '2026-12-27', 'status' => 'Confirmed', 'dan_membership_active' => false, 'current_savings' => 5000]],
            'trip_candidate_sites' => [
                ['uuid' => 'cand-0001', 'trip_uuid' => 'trip-0001', 'dive_site_uuid' => 'site-0001', 'name' => 'Doodles Reef', 'is_selected' => 1],
                ['uuid' => 'cand-0002', 'trip_uuid' => 'trip-0001', 'name' => 'Pinnacles', 'is_selected' => 1],
            ],
            'trip_planning_items' => [['uuid' => 'plan-0001', 'trip_uuid' => 'trip-0001', 'section' => 'Research', 'item_text' => 'Flights', 'is_done' => 0, 'sort_order' => 4]],
            'trip_budget_categories' => [['uuid' => 'budg-0001', 'trip_uuid' => 'trip-0001', 'category' => 'Diving', 'planned_amount' => 9500]],
            'trip_costs' => [['uuid' => 'cost-0001', 'trip_uuid' => 'trip-0001', 'category' => 'Diving', 'description' => 'Deposit', 'amount' => 2000, 'cost_date' => '2026-10-01']],
            'dives' => [['uuid' => 'dive-0001', 'dive_number' => 99, 'dive_date' => '2026-12-19', 'start_time' => '08:30', 'duration_minutes' => 48, 'max_depth_m' => 17.4,
                'dive_site_uuid' => 'site-0001', 'dive_site_name' => 'Doodles Reef', 'trip_uuid' => 'trip-0001', 'current' => 'Mild', 'source' => 'computer_import']],
            'dive_equipment' => [['uuid' => 'used-0001', 'dive_uuid' => 'dive-0001', 'equipment_uuid' => 'gear-0001']],
            'dive_signatures' => [['uuid' => 'sign-0001', 'dive_uuid' => 'dive-0001', 'role' => 'buddy', 'signer_name' => 'Sam', 'png_base64' => self::png()]],
            'species_encounters' => [['uuid' => 'seen-0001', 'species_uuid' => 'spec-0001', 'dive_uuid' => 'dive-0001', 'encounter_date' => '2026-12-19']],
            'certifications' => [
                ['uuid' => 'cert-0002', 'name' => 'Advanced Open Water', 'agency' => 'PADI', 'issue_date' => '2024-02-01', 'previous_certification_uuid' => 'cert-0001'],
                ['uuid' => 'cert-0001', 'name' => 'Open Water', 'agency' => 'PADI', 'issue_date' => '2023-02-01'],
            ],
            'goals' => [['uuid' => 'goal-0001', 'title' => '100 dives', 'goal_type' => 'dive_count', 'target_count' => 100, 'status' => 'active']],
            'species_goals' => [['uuid' => 'sgoa-0001', 'title' => 'Five sharks', 'target_count' => 5, 'category_filter' => 'Shark']],
            'bucket_list_items' => [['uuid' => 'buck-0001', 'title' => 'Dive Doodles', 'category' => 'Dive Site', 'priority' => 'High', 'status' => 'done',
                'achieved_at' => '2026-12-19T09:30:00', 'dive_site_uuid' => 'site-0001', 'dive_uuid' => 'dive-0001']],
        ];
    }

    private static function png(): string
    {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($image);

        return base64_encode((string) ob_get_clean());
    }

    private function import(array $data, array $groups = self::ALL, bool $phoneWins = false): array
    {
        return AppImportService::commit($this->stage($data), $this->accountId, $this->userId, $groups, $phoneWins);
    }

    private function stage(array $data): string
    {
        return AppImportService::stage($this->accountId, 'export.json', json_encode(['format' => 'divingos-app-export', 'version' => 1, 'exported_at' => '2026-12-20T10:00:00', 'data' => $data]));
    }

    private function rows(string $table, string $where = 'account_id = ?'): array
    {
        $stmt = Connection::pdo()->prepare("SELECT * FROM {$table} WHERE {$where} ORDER BY id");
        $stmt->execute([$this->accountId]);

        return $stmt->fetchAll();
    }

    private function tripRows(string $table): array
    {
        return $this->rows($table, 'trip_id IN (SELECT id FROM trips WHERE account_id = ?)');
    }

    public function testPreviewWritesNothing(): void
    {
        $preview = AppImportService::preview($this->stage(self::data()), $this->accountId, $this->userId);

        $this->assertSame(0, $preview['totals']['skipped'], implode(', ', $preview['warnings']));
        $this->assertSame([], $preview['warnings']);
        $this->assertSame(1, $preview['groups']['dives']['dives']['new']);
        $this->assertSame(1, $preview['groups']['dives']['dive_signatures']['new']);
        $this->assertSame([], $this->rows('dives'));
        $this->assertSame([], $this->rows('species'));
        $this->assertSame([], $this->rows('app_import_links'));
    }

    public function testImportsEverythingWithItsLinks(): void
    {
        $result = $this->import(self::data());
        $this->assertSame(0, $result['totals']['skipped'], implode(', ', $result['warnings']));

        $site = $this->rows('dive_sites')[0];
        $trip = $this->rows('trips')[0];
        $dive = $this->rows('dives')[0];
        [$species, $child] = $this->rows('species');
        $this->assertSame((int) $site['id'], (int) $dive['dive_site_id']);
        $this->assertSame((int) $trip['id'], (int) $dive['trip_id']);
        $this->assertSame('08:30:00', $dive['start_time']);
        $this->assertSame('Mild', $dive['current']);
        $this->assertSame('computer_import', $dive['source']);
        $this->assertSame(1, (int) $site['is_favourite']);
        $this->assertSame((int) $species['id'], (int) $child['parent_species_id']);
        $this->assertSame('pending', $species['review_status']);
        $this->assertSame(1, (int) $this->rows('species_tracking')[0]['is_wanted']);
        $this->assertCount(2, $this->rows('species_aliases', 'species_id IN (SELECT id FROM species WHERE account_id = ?)'));
        $this->assertSame((int) $dive['id'], (int) $this->rows('species_encounters')[0]['dive_id']);
        $this->assertCount(1, $this->rows('dive_site_species'));
        $this->assertCount(1, $this->rows('dive_signatures'));
        $this->assertCount(1, $this->rows('dive_equipment', 'dive_id IN (SELECT id FROM dives WHERE account_id = ?)'));
        $this->assertSame('2027-01-10', $this->rows('equipment_maintenance')[0]['next_due_date']);

        // Only the phone's checklist, not the site's default steps as well; one chosen site per trip.
        $this->assertCount(1, $this->tripRows('trip_planning_items'));
        $this->assertSame([1, 0], array_map('intval', array_column($this->tripRows('trip_candidate_sites'), 'is_selected')));
        $this->assertSame((int) $site['id'], (int) $this->tripRows('trip_candidate_sites')[0]['linked_dive_site_id']);

        $certs = array_column($this->rows('certifications'), null, 'name');
        $this->assertSame((int) $certs['Open Water']['id'], (int) $certs['Advanced Open Water']['previous_certification_id']);
        $bucket = $this->rows('bucket_list_items')[0];
        $this->assertSame('2026-12-19 09:30:00', $bucket['achieved_at']);
        $this->assertSame((int) $dive['id'], (int) $bucket['linked_dive_id']);
    }

    public function testImportingAgainOnlyAppliesWhatChangedOnThePhone(): void
    {
        $data = self::data();
        $this->import($data);

        $again = $this->import($data);
        $this->assertSame(0, $again['totals']['new'] + $again['totals']['updated']);

        $data['dives'][0]['notes'] = 'Two potato bass';
        $data['dives'][0]['max_depth_m'] = 18.1;
        $data['trip_planning_items'][0]['is_done'] = 1;
        $data['bucket_list_items'][0]['notes'] = '';
        $third = $this->import($data);
        $this->assertSame(0, $third['totals']['new']);
        $this->assertSame(2, $third['totals']['updated']);
        $this->assertSame('Two potato bass', $this->rows('dives')[0]['notes']);
        $this->assertEqualsWithDelta(18.1, (float) $this->rows('dives')[0]['max_depth_m'], 0.001);
        $this->assertSame(1, (int) $this->tripRows('trip_planning_items')[0]['is_done']);
    }

    public function testKeepsGearTypesThatAreNotInThePickList(): void
    {
        $data = self::data();
        $data['equipment'][] = ['uuid' => 'gear-0002', 'equipment_type' => 'Torch', 'manufacturer' => 'Bigblue'];
        $this->import($data);
        $this->assertContains('Torch', array_column($this->rows('equipment'), 'equipment_type'));
    }

    public function testRenumberingOnThePhoneChangesNothing(): void
    {
        $data = self::data();
        $this->import($data);
        $number = $this->rows('dives')[0]['dive_number'];

        $data['dives'][0]['dive_number'] = 500;
        $this->assertSame(0, $this->import($data)['totals']['updated']);
        $data['dives'][0]['buddy'] = 'Alex';
        $this->import($data, self::ALL, true);
        $this->assertSame('Alex', $this->rows('dives')[0]['buddy']);
        $this->assertEquals($number, $this->rows('dives')[0]['dive_number']);
    }

    public function testEditsMadeOnTheWebsiteAreKeptUnlessThePhoneWins(): void
    {
        $data = self::data();
        $this->import($data);
        Connection::pdo()->prepare("UPDATE dives SET max_depth_m = 20, updated_at = NOW() + INTERVAL 1 MINUTE WHERE account_id = ?")->execute([$this->accountId]);

        $data['dives'][0]['max_depth_m'] = 18.1;
        $data['dives'][0]['buddy'] = 'Sam';
        $this->import($data);
        $dive = $this->rows('dives')[0];
        $this->assertEqualsWithDelta(20, (float) $dive['max_depth_m'], 0.001);
        $this->assertSame('Sam', $dive['buddy']);

        $this->import($data, self::ALL, true);
        $this->assertEqualsWithDelta(18.1, (float) $this->rows('dives')[0]['max_depth_m'], 0.001);
    }

    public function testRecognisesWhatIsAlreadyOnTheWebsite(): void
    {
        DiveSiteService::create($this->accountId, $this->userId, ['name' => 'doodles reef', 'notes' => 'Mine'], 'metric');
        DiveService::create($this->accountId, $this->userId, ['dive_number' => 12, 'dive_date' => '2026-12-19', 'start_time' => '08:33', 'dive_site_name' => 'Doodles', 'max_depth' => 17], 'metric');

        $this->import(self::data());

        $this->assertCount(1, $this->rows('dive_sites'));
        $this->assertCount(1, $this->rows('dives'));
        $dive = $this->rows('dives')[0];
        $this->assertSame(12, (int) $dive['dive_number']);
        $this->assertEqualsWithDelta(17, (float) $dive['max_depth_m'], 0.001);
        $this->assertSame(48, (int) $dive['duration_minutes']);
    }

    public function testTakenDiveNumberAndBadValuesDoNotStopTheImport(): void
    {
        DiveService::create($this->accountId, $this->userId, ['dive_number' => 99, 'dive_date' => '2020-01-01', 'dive_site_name' => 'Elsewhere'], 'metric');
        $data = self::data();
        $data['dives'][0] += ['water_temp_c' => 'warm', 'buddy' => str_repeat('x', 200), 'account_id' => 1, 'id' => 1];
        $data['dives'][] = ['uuid' => 'dive-0002', 'dive_site_name' => 'No date'];
        $data['trips'][0]['status'] = 'Dreaming';

        $result = $this->import($data);

        $dives = $this->rows('dives');
        $this->assertCount(2, $dives);
        $this->assertNull($dives[1]['dive_number']);
        $this->assertNull($dives[1]['water_temp_c']);
        $this->assertSame(150, mb_strlen($dives[1]['buddy']));
        $this->assertSame('Planning', $this->rows('trips')[0]['status']);
        $this->assertSame(1, $result['groups']['dives']['dives']['skipped']);
        $this->assertCount(5, $result['warnings']);
    }

    public function testUntickedSectionsAreLeftOutAndCanFollowLater(): void
    {
        $this->import(self::data(), ['dives']);
        $this->assertSame([], $this->rows('trips'));
        $this->assertNull($this->rows('dives')[0]['trip_id']);

        $this->import(self::data());
        $this->assertCount(1, $this->rows('dives'));
        $this->assertSame((int) $this->rows('trips')[0]['id'], (int) $this->rows('dives')[0]['trip_id']);
    }

    public function testTheOfficialCatalogueIsOnlyTrackedNotEdited(): void
    {
        $official = Connection::pdo()->query('SELECT id, common_name, description FROM species WHERE account_id IS NULL AND is_group = 0 LIMIT 1')->fetch();
        if ($official === false) {
            $this->markTestSkipped('No catalogue species.');
        }
        $this->import(['species' => [['uuid' => 'spec-0009', 'common_name' => $official['common_name'], 'description' => 'Overwritten', 'is_wanted' => true]]]);

        $this->assertSame([], $this->rows('species'));
        $this->assertSame((int) $official['id'], (int) $this->rows('species_tracking')[0]['species_id']);
        $stmt = Connection::pdo()->prepare('SELECT description FROM species WHERE id = ?');
        $stmt->execute([$official['id']]);
        $this->assertSame($official['description'], $stmt->fetchColumn());
    }

    private function export(): array
    {
        $file = json_decode(AppExportService::build($this->accountId, $this->userId)['json'], true);
        $this->assertSame('divingos-website-export', $file['format']);

        return $file;
    }

    public function testExportGivesThePhoneItsOwnRecordsBackUnchanged(): void
    {
        $data = self::data();
        $data['dives'][0]['max_depth_m'] = 17.4321; // more precise than the website's column
        $data['dives'][0]['buddy'] = str_repeat('x', 200);
        $this->import($data);
        $export = $this->export()['data'];

        $this->assertSame(array_keys($data), array_values(array_intersect(array_keys($data), array_keys($export))));
        foreach ($data as $entity => $rows) {
            $out = array_column($export[$entity], null, 'uuid');
            foreach ($rows as $row) {
                foreach ($row as $key => $value) {
                    if (in_array($key, ['png_base64', 'achieved_at', 'is_selected'], true) || $value === false) {
                        continue;
                    }
                    $this->assertEquals($value, $out[$row['uuid']][$key] ?? null, "{$entity}.{$key}");
                }
                if ($entity !== 'trip_candidate_sites') {
                    // A null here is a default the website filled in, not a change to something the phone sent.
                    $this->assertSame([], array_filter($out[$row['uuid']]['was'] ?? [], static fn ($v) => $v !== null), $entity);
                }
            }
        }
        $this->assertNotFalse(getimagesizefromstring(base64_decode($export['dive_signatures'][0]['png_base64'])));
        $this->assertSame(0, $this->import(['dives' => $export['dives']] + $data)['totals']['new']);
    }

    public function testExportSaysWhatChangedOnTheWebsite(): void
    {
        $this->import(self::data());
        Connection::pdo()->prepare("UPDATE dives SET buddy = 'Alex', max_depth_m = 20, updated_at = NOW() WHERE account_id = ?")->execute([$this->accountId]);

        $dive = $this->export()['data']['dives'][0];
        $this->assertSame('Alex', $dive['buddy']);
        $this->assertEquals(['buddy' => null, 'max_depth_m' => 17.4], $dive['was']);
        $this->assertNotEmpty($dive['was_at']);
    }

    public function testRecordsMadeOnTheWebsiteKeepOneUuidAndComeBackAsUpdates(): void
    {
        DiveService::create($this->accountId, $this->userId, ['dive_number' => 12, 'dive_date' => '2026-12-01', 'start_time' => '09:00', 'dive_site_name' => 'Doodles', 'max_depth' => 17, 'buddy' => 'Sam'], 'metric');
        $first = $this->export();
        $second = $this->export();
        $dive = $first['data']['dives'][0];
        $this->assertSame($dive['uuid'], $second['data']['dives'][0]['uuid']);
        $this->assertArrayNotHasKey('was_at', $dive);

        // A phone that never took this file in may only fill in blanks.
        $changed = ['buddy' => 'Alex', 'notes' => 'From the phone'] + $dive;
        $this->import(['dives' => [$changed]]);
        $this->assertSame('Sam', $this->rows('dives')[0]['buddy']);
        $this->assertSame('From the phone', $this->rows('dives')[0]['notes']);
    }

    public function testPhoneEditsWinOnceItHasSeenTheWebsitesVersion(): void
    {
        DiveService::create($this->accountId, $this->userId, ['dive_date' => '2026-12-01', 'start_time' => '09:00', 'dive_site_name' => 'Doodles', 'buddy' => 'Sam'], 'metric');
        Connection::pdo()->prepare('UPDATE dives SET created_at = NOW() - INTERVAL 1 HOUR, updated_at = NOW() - INTERVAL 1 HOUR WHERE account_id = ?')->execute([$this->accountId]);
        $file = $this->export();
        $edited = ['buddy' => 'Alex', 'website_seen_at' => $file['exported_at']] + $file['data']['dives'][0];

        $this->assertSame(1, $this->import(['dives' => [$edited]])['totals']['updated']);
        $this->assertSame('Alex', $this->rows('dives')[0]['buddy']);

        // Changed here after the phone took its copy: the website's value stays.
        Connection::pdo()->prepare("UPDATE dives SET buddy = 'Kim', updated_at = NOW() + INTERVAL 1 MINUTE WHERE account_id = ?")->execute([$this->accountId]);
        $this->import(['dives' => [['buddy' => 'Robin'] + $edited]]);
        $this->assertSame('Kim', $this->rows('dives')[0]['buddy']);
    }

    public function testExportLeavesOutOtherAccountsAndUnusedCatalogueSpecies(): void
    {
        $this->assertSame([], $this->export()['data']);
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('made by this website');
        AppImportService::stage($this->accountId, 'x.json', AppExportService::build($this->accountId, $this->userId)['json']);
    }

    public function testRejectsOtherFilesAndOtherAccounts(): void
    {
        $token = $this->stage(self::data());
        $this->assertNull(AppImportService::preview($token, $this->accountId + 1, $this->userId));
        $this->assertNull(AppImportService::preview('../../../etc/passwd', $this->accountId, $this->userId));
        AppImportService::cancel($token, $this->accountId);

        $this->expectException(\InvalidArgumentException::class);
        AppImportService::stage($this->accountId, 'x.json', '{"dives": []}');
    }
}
