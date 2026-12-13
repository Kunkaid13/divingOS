<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\DiveSites\DiveSiteService;
use DivingOS\Modules\DiveSites\DiveSiteSpeciesService;
use DivingOS\Modules\Species\SpeciesImportService;
use DivingOS\Modules\Species\SpeciesService;
use DivingOS\Modules\Species\SpeciesTrackingService;
use PHPUnit\Framework\TestCase;

final class SpeciesImportServiceTest extends TestCase
{
    private int $userId;
    private int $accountId;

    protected function setUp(): void
    {
        $pdo = Connection::pdo();
        $pdo->prepare('INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, NOW())')
            ->execute(['speciesimport+' . bin2hex(random_bytes(6)) . '@example.test', password_hash('x', PASSWORD_DEFAULT), 'Species Import']);
        $this->userId = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO accounts (name, type, owner_user_id, status, created_at) VALUES ('Test', 'individual', ?, 'active', NOW())")
            ->execute([$this->userId]);
        $this->accountId = (int) $pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        $pdo = Connection::pdo();
        $pdo->prepare('DELETE FROM dive_site_species WHERE account_id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM species_tracking WHERE account_id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM species_aliases WHERE species_id IN (SELECT id FROM species WHERE account_id = ?)')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM searchable_index WHERE account_id = ?')->execute([$this->accountId]);
        $pdo->prepare('UPDATE species SET parent_species_id = NULL WHERE account_id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM species WHERE account_id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM dive_sites WHERE account_id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM accounts WHERE id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);
    }

    public function testParsesSpreadsheetWithCoralsAndNormalisesValues(): void
    {
        $csv = "Name,Scientific name,Type,Depth,IUCN,Difficulty,Other names,Want to see,Dive sites\n"
            . "Whip coral,Junceella sp.,Hard coral,10-60,,easy,Sea whip; Wire coral,,Doodles | Common\n"
            . "Sea fan,,,5 to 40,NT,,,yes,\n"
            . "Potato bass,Epinephelus tukula,Fish,,LC,hard,,y,Doodles (rare); Anchor\n"
            . ",,Fish,,,,,,\n";

        $rows = SpeciesImportService::parse($csv);

        $this->assertCount(4, $rows);
        $this->assertSame('Coral', $rows[0]['category']);
        $this->assertFalse($rows[0]['category_guessed']);
        $this->assertSame([10.0, 60.0], [$rows[0]['depth_range_min_m'], $rows[0]['depth_range_max_m']]);
        $this->assertSame('Easy', $rows[0]['difficulty']);
        $this->assertSame(['Sea whip', 'Wire coral'], $rows[0]['aliases']);
        $this->assertSame([['name' => 'Doodles', 'likelihood' => 'Common']], $rows[0]['dive_sites']);

        $this->assertSame('Coral', $rows[1]['category']);
        $this->assertTrue($rows[1]['category_guessed']);
        $this->assertSame('Near Threatened', $rows[1]['conservation_status']);
        $this->assertTrue($rows[1]['wanted']);

        $this->assertSame('Difficult', $rows[2]['difficulty']);
        $this->assertSame([['name' => 'Doodles', 'likelihood' => 'Rare'], ['name' => 'Anchor', 'likelihood' => null]], $rows[2]['dive_sites']);

        $this->assertSame(['No name'], $rows[3]['errors']);
    }

    public function testPlainListAndCoralCategoryGuesses(): void
    {
        $rows = SpeciesImportService::parse("Brain coral\n• Sea fans\nBlack coral\nSea anemone\nSeagrass\nBlue sponge\nCoral rock-cod\n");

        $this->assertSame(
            ['Coral', 'Coral', 'Coral', 'Coral', 'Flora', 'Other', 'Fish'],
            array_column($rows, 'category')
        );
        $this->assertSame('Sea fans', $rows[1]['common_name']);
        $this->assertSame('Coral', SpeciesImportService::category('soft corals'));
        $this->assertSame('Coral', SpeciesImportService::category('Gorgonian'));
        $this->assertNull(SpeciesImportService::category('banana'));
    }

    public function testCommitCreatesSpeciesAliasesWantedAndSiteLinks(): void
    {
        $siteId = (int) DiveSiteService::create($this->accountId, $this->userId, ['name' => 'Doodles'], 'metric')['id'];
        $csv = "common_name,category,aliases,wanted,dive_sites,description\n"
            . "Zz Whip coral,Coral,Zz Sea whip,yes,Doodles | Common; Nowhere Reef,Long whips\n"
            . "Zz Skip me,Fish,,,,\n";
        $token = SpeciesImportService::stage($this->accountId, 'test.csv', $csv);

        $preview = SpeciesImportService::preview($token, $this->accountId);
        $this->assertNull($preview['rows'][0]['match']);
        $this->assertSame($siteId, $preview['rows'][0]['dive_sites'][0]['site']['id']);
        $this->assertNull($preview['rows'][0]['dive_sites'][1]['site']);

        $result = SpeciesImportService::commit($token, $this->accountId, $this->userId, [0], 'fill');
        $this->assertSame(['created' => 1, 'updated' => 0, 'skipped' => 1, 'linked' => 1], $result);

        $id = DiveSiteSpeciesService::findByName('zz sea whip', $this->accountId);
        $this->assertNotNull($id);
        $species = SpeciesService::find($id, $this->accountId);
        $this->assertSame('Coral', $species['category']);
        $this->assertSame('Zz Whip coral', $species['common_name']);
        $this->assertSame(1, (int) SpeciesTrackingService::getTracking($id, $this->accountId)['is_wanted']);
        $this->assertSame('Common', DiveSiteSpeciesService::listForSite($siteId, $this->accountId)[0]['likelihood']);
        $this->assertNull(SpeciesImportService::preview($token, $this->accountId), 'stage is removed after commit');
    }

    public function testFillOnlyFillsBlanksOnOwnSpecies(): void
    {
        $own = SpeciesService::create($this->accountId, $this->userId, ['common_name' => 'Zz Sea fan', 'category' => 'Coral', 'description' => 'Mine']);
        $token = SpeciesImportService::stage($this->accountId, 'x.csv', "name,description,habitat,depth\nZz sea fans,Theirs,Reef walls,5-40\n");

        $preview = SpeciesImportService::preview($token, $this->accountId);
        $this->assertSame((int) $own['id'], $preview['rows'][0]['match']['id']);
        $this->assertTrue($preview['rows'][0]['match']['own']);

        $result = SpeciesImportService::commit($token, $this->accountId, $this->userId, [0], 'fill');
        $this->assertSame(1, $result['updated']);

        $after = SpeciesService::find((int) $own['id'], $this->accountId);
        $this->assertSame('Mine', $after['description']);
        $this->assertSame('Reef walls', $after['habitat']);
        $this->assertSame('Coral', $after['category']);
        $this->assertEqualsWithDelta(40.0, (float) $after['depth_range_max_m'], 0.01);
    }

    public function testMatchesAnExistingSpeciesByOneOfTheRowsOtherNames(): void
    {
        $own = SpeciesService::create($this->accountId, $this->userId, ['common_name' => 'Zz Kingfish', 'category' => 'Fish']);
        $token = SpeciesImportService::stage($this->accountId, 'x.csv', "name,scientific_name,aliases\nZz Giant trevally,Caranx ignobilis,Zz Kingfish; GT\n");

        $this->assertSame((int) $own['id'], SpeciesImportService::preview($token, $this->accountId)['rows'][0]['match']['id']);
        SpeciesImportService::commit($token, $this->accountId, $this->userId, [0], 'fill');

        $after = SpeciesService::find((int) $own['id'], $this->accountId);
        $this->assertSame('Caranx ignobilis', $after['scientific_name']);
        $this->assertContains('GT', array_column(SpeciesService::listAliases((int) $own['id']), 'common_name'));
    }

    public function testRepeatedNamesAndOtherAccountsStagesAreRejected(): void
    {
        $token = SpeciesImportService::stage($this->accountId, 'x.csv', "Zz Brain coral\nzz brain coral\n");
        $preview = SpeciesImportService::preview($token, $this->accountId);
        $this->assertSame([], $preview['rows'][0]['errors']);
        $this->assertNotSame([], $preview['rows'][1]['errors']);
        $this->assertNull(SpeciesImportService::preview($token, $this->accountId + 999999));
        SpeciesImportService::cancel($token, $this->accountId);
        $this->assertNull(SpeciesImportService::preview($token, $this->accountId));
    }
}
