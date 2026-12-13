<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\DiveSites\DiveSiteImportService;
use DivingOS\Modules\DiveSites\DiveSiteService;
use DivingOS\Modules\DiveSites\DiveSiteSpeciesService;
use PHPUnit\Framework\TestCase;

final class DiveSiteSpeciesServiceTest extends TestCase
{
    private int $userId;
    private int $accountId;

    protected function setUp(): void
    {
        $pdo = Connection::pdo();
        $pdo->prepare('INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, NOW())')
            ->execute(['sitespecies+' . bin2hex(random_bytes(6)) . '@example.test', password_hash('x', PASSWORD_DEFAULT), 'Site Species']);
        $this->userId = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO accounts (name, type, owner_user_id, status, created_at) VALUES ('Test', 'individual', ?, 'active', NOW())")
            ->execute([$this->userId]);
        $this->accountId = (int) $pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        $pdo = Connection::pdo();
        $pdo->prepare('DELETE FROM dive_site_species WHERE account_id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM searchable_index WHERE account_id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM species WHERE account_id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM dive_sites WHERE account_id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM accounts WHERE id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);
    }

    private function site(string $name = 'Doodles'): int
    {
        return (int) DiveSiteService::create($this->accountId, $this->userId, ['name' => $name], 'metric')['id'];
    }

    public function testLinksExistingCatalogueSpeciesByNameAndPlural(): void
    {
        $catalogueId = (int) Connection::pdo()->query("SELECT id FROM species WHERE account_id IS NULL AND common_name = 'Bull Shark'")->fetchColumn();
        if ($catalogueId === 0) {
            $this->markTestSkipped('Official species not seeded.');
        }
        $siteId = $this->site();

        $result = DiveSiteSpeciesService::linkByName($siteId, $this->accountId, $this->userId, 'bull sharks', 'Rare');

        $this->assertSame($catalogueId, $result['species_id']);
        $this->assertFalse($result['created_species']);
        $list = DiveSiteSpeciesService::listForSite($siteId, $this->accountId);
        $this->assertCount(1, $list);
        $this->assertSame('Rare', $list[0]['likelihood']);
        $this->assertSame('Doodles', DiveSiteSpeciesService::sitesForSpecies($catalogueId, $this->accountId)[0]['name']);
    }

    public function testUnknownNameCreatesAPrivateSpeciesWithAGuessedCategory(): void
    {
        $siteId = $this->site();

        $result = DiveSiteSpeciesService::linkByName($siteId, $this->accountId, $this->userId, 'Leopard whipray', 'Occasional');

        $this->assertTrue($result['created_species']);
        $row = Connection::pdo()->query('SELECT account_id, category FROM species WHERE id = ' . $result['species_id'])->fetch();
        $this->assertSame($this->accountId, (int) $row['account_id']);
        $this->assertSame('Ray', $row['category']);

        // Linking again doesn't duplicate, and reuses the private species.
        $again = DiveSiteSpeciesService::linkByName($siteId, $this->accountId, $this->userId, 'leopard whipray');
        $this->assertSame($result['species_id'], $again['species_id']);
        $this->assertFalse($again['linked']);
        $this->assertCount(1, DiveSiteSpeciesService::listForSite($siteId, $this->accountId));
    }

    public function testCategoryGuesses(): void
    {
        $this->assertSame('Crustacean', DiveSiteSpeciesService::guessCategory('Peacock mantis shrimp'));
        $this->assertSame('Cephalopod', DiveSiteSpeciesService::guessCategory('Day octopus'));
        $this->assertSame('Fish', DiveSiteSpeciesService::guessCategory('Anemonefish'));
        $this->assertSame('Fish', DiveSiteSpeciesService::guessCategory('Gray angelfish'));
        $this->assertSame('Other', DiveSiteSpeciesService::guessCategory('Feather stars'));
        $this->assertSame('Fish', DiveSiteSpeciesService::guessCategory('Coral rock-cod'));
        $this->assertSame('Fish', DiveSiteSpeciesService::guessCategory('Honeycomb moray'));
        $this->assertSame('Ray', DiveSiteSpeciesService::guessCategory('Blue-spotted ribbontail rays'));
        $this->assertSame('Coral', DiveSiteSpeciesService::guessCategory('Sea anemone'));
        $this->assertSame('Shark', DiveSiteSpeciesService::guessCategory('Whitetip reef shark'));
    }

    public function testUnlinkOnlyWithinTheAccount(): void
    {
        $siteId = $this->site();
        DiveSiteSpeciesService::linkByName($siteId, $this->accountId, $this->userId, 'Potato bass');
        $linkId = (int) DiveSiteSpeciesService::listForSite($siteId, $this->accountId)[0]['link_id'];

        $this->assertFalse(DiveSiteSpeciesService::unlink($linkId, $siteId, $this->accountId + 1));
        $this->assertTrue(DiveSiteSpeciesService::unlink($linkId, $siteId, $this->accountId));
        $this->assertSame([], DiveSiteSpeciesService::listForSite($siteId, $this->accountId));
    }

    public function testImportSpeciesColumn(): void
    {
        $rows = DiveSiteImportService::parse(
            "name,species\nDoodles,\"Potato bass | Common; Leopard whipray (Occasional); Nudibranchs; potato bass\"\n",
            'sites.csv'
        );
        $this->assertSame([
            ['name' => 'Potato bass', 'likelihood' => 'Common'],
            ['name' => 'Leopard whipray', 'likelihood' => 'Occasional'],
            ['name' => 'Nudibranchs', 'likelihood' => null],
        ], $rows[0]['species']);

        $tmp = tempnam(sys_get_temp_dir(), 'sites');
        file_put_contents($tmp, "name,species\nDoodles,\"Potato bass | Common; Leopard whipray | Occasional\"\n");
        $token = DiveSiteImportService::upload($this->accountId, ['name' => 's.csv', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmp)]);
        DiveSiteImportService::commit($token, $this->accountId, $this->userId, [0], 'skip');

        $siteId = (int) Connection::pdo()->query('SELECT id FROM dive_sites WHERE account_id = ' . $this->accountId)->fetchColumn();
        $names = array_column(DiveSiteSpeciesService::listForSite($siteId, $this->accountId), 'likelihood', 'common_name');
        $this->assertSame(['Potato bass' => 'Common', 'Leopard whipray' => 'Occasional'], $names);
    }
}
