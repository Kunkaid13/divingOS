<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\DiveSites\DiveSiteImportService;
use PHPUnit\Framework\TestCase;

final class DiveSiteImportServiceTest extends TestCase
{
    private ?int $userId = null;
    private ?int $accountId = null;

    protected function tearDown(): void
    {
        $pdo = Connection::pdo();
        if ($this->accountId !== null) {
            $pdo->prepare('DELETE FROM searchable_index WHERE account_id = ?')->execute([$this->accountId]);
            $pdo->prepare('DELETE FROM dive_sites WHERE account_id = ?')->execute([$this->accountId]);
            $pdo->prepare('DELETE FROM accounts WHERE id = ?')->execute([$this->accountId]);
        }
        if ($this->userId !== null) {
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);
        }
    }

    private function makeAccount(): int
    {
        $pdo = Connection::pdo();
        $pdo->prepare('INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, NOW())')
            ->execute(['siteimport+' . bin2hex(random_bytes(6)) . '@example.test', password_hash('x', PASSWORD_DEFAULT), 'Site Importer']);
        $this->userId = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO accounts (name, type, owner_user_id, status, created_at) VALUES ('Test', 'individual', ?, 'active', NOW())")
            ->execute([$this->userId]);
        $this->accountId = (int) $pdo->lastInsertId();

        return $this->accountId;
    }

    private function stage(int $accountId, string $contents, string $name): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'sites');
        file_put_contents($tmp, $contents);

        return DiveSiteImportService::upload($accountId, ['name' => $name, 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => strlen($contents)]);
    }

    public function testCsvWithAliasesUnitsAndSemicolons(): void
    {
        $csv = "\xEF\xBB\xBFSite Name;Lat;Lng;Country;Type;Water;Max depth (ft)\n"
            . "Aliwal Shoal;-30.2650;30.8270;South Africa;reef dive;Sea;60\n"
            . ";1;2;;;;\n"
            . "Bad pin;95;10;;;;\n";
        $rows = DiveSiteImportService::parse($csv, 'sites.csv');

        $this->assertCount(3, $rows);
        $this->assertSame('Aliwal Shoal', $rows[0]['name']);
        $this->assertSame(-30.265, $rows[0]['latitude']);
        $this->assertSame('Reef', $rows[0]['site_type']);
        $this->assertSame('Ocean', $rows[0]['water_body_type']);
        $this->assertSame(18.3, $rows[0]['typical_depth_m']);
        $this->assertSame([], $rows[0]['errors']);
        $this->assertContains('No name', $rows[1]['errors']);
        $this->assertContains('Latitude must be between -90 and 90', $rows[2]['errors']);
    }

    public function testCsvNeedsANameColumn(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DiveSiteImportService::parse("lat,lon\n1,2\n", 'x.csv');
    }

    public function testDegreesMinutesSecondsAndCoordinatePairs(): void
    {
        $rows = DiveSiteImportService::parse("name,latitude,longitude,gps\nA,26°50'12\"S,32°54'0\"E,\nB,,,\"-26.5, 32.9\"\n", 's.csv');

        $this->assertEqualsWithDelta(-26.836667, $rows[0]['latitude'], 0.00001);
        $this->assertEqualsWithDelta(32.9, $rows[0]['longitude'], 0.00001);
        $this->assertSame(-26.5, $rows[1]['latitude']);
        $this->assertSame(32.9, $rows[1]['longitude']);
    }

    public function testGpxWaypoints(): void
    {
        $gpx = '<?xml version="1.0"?><gpx version="1.1" xmlns="http://www.topografix.com/GPX/1/1">'
            . '<wpt lat="-26.85" lon="32.90"><name>Anchor</name><desc>Two ledges</desc><cmt>Advanced</cmt><type>Reef</type></wpt>'
            . '<wpt lat="-26.80" lon="32.91"><name>Doodles</name></wpt></gpx>';
        $rows = DiveSiteImportService::parse($gpx, 'pins.gpx');

        $this->assertCount(2, $rows);
        $this->assertSame('Anchor', $rows[0]['name']);
        $this->assertSame(-26.85, $rows[0]['latitude']);
        $this->assertSame(32.9, $rows[0]['longitude']);
        $this->assertSame('Two ledges', $rows[0]['description']);
        $this->assertSame('Advanced', $rows[0]['notes']);
        $this->assertSame('Reef', $rows[0]['site_type']);
    }

    public function testKmlFromGoogleMyMapsWithExtendedData(): void
    {
        $kml = '<?xml version="1.0" encoding="UTF-8"?><kml xmlns="http://www.opengis.net/kml/2.2"><Document><Folder>'
            . '<Placemark><name>Pinnacles</name><description><![CDATA[Big fish<br>Strong current]]></description>'
            . '<ExtendedData><Data name="Country"><value>Mozambique</value></Data><Data name="Depth (m)"><value>36</value></Data></ExtendedData>'
            . '<Point><coordinates>32.95,-26.75,0</coordinates></Point></Placemark>'
            . '<Placemark><name>Route</name><LineString><coordinates>1,2,0 3,4,0</coordinates></LineString></Placemark>'
            . '</Folder></Document></kml>';
        $rows = DiveSiteImportService::parse($kml, 'my-map.kml');

        $this->assertCount(1, $rows, 'Lines are not sites.');
        $this->assertSame('Pinnacles', $rows[0]['name']);
        $this->assertSame(-26.75, $rows[0]['latitude']);
        $this->assertSame(32.95, $rows[0]['longitude']);
        $this->assertSame('Mozambique', $rows[0]['country']);
        $this->assertSame(36.0, $rows[0]['typical_depth_m']);
        $this->assertSame("Big fish\nStrong current", $rows[0]['description']);
    }

    public function testXmlWithDoctypeIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DiveSiteImportService::parse('<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><gpx><wpt lat="1" lon="1"><name>&e;</name></wpt></gpx>', 'x.gpx');
    }

    public function testStageReviewAndCommitWithDuplicates(): void
    {
        $accountId = $this->makeAccount();
        $pdo = Connection::pdo();
        $pdo->prepare("INSERT INTO dive_sites (account_id, name, latitude, longitude, country, is_favourite, created_at) VALUES (?, 'Anchor Reef', NULL, NULL, NULL, 0, NOW())")
            ->execute([$accountId]);
        $pdo->prepare("INSERT INTO dive_sites (account_id, name, latitude, longitude, notes, is_favourite, created_at) VALUES (?, 'Old Pin', -26.000000, 32.000000, 'mine', 0, NOW())")
            ->execute([$accountId]);

        $token = $this->stage($accountId, "name,latitude,longitude,country,notes\n"
            . "anchor reef,-26.85,32.9,Mozambique,\n"   // same name, different case
            . "Next door,-26.0005,32.0005,Mozambique,theirs\n" // ~70 m from Old Pin
            . "Brand new,-27,33,Mozambique,\n"
            . "Unticked,-28,34,,\n", 'sites.csv');

        $this->assertNull(DiveSiteImportService::preview($token, $accountId + 1), 'Another account cannot see the stage.');

        $preview = DiveSiteImportService::preview($token, $accountId);
        $this->assertSame('same name', $preview['rows'][0]['match']['reason']);
        $this->assertSame('same spot', $preview['rows'][1]['match']['reason']);
        $this->assertNull($preview['rows'][2]['match']);

        $result = DiveSiteImportService::commit($token, $accountId, $this->userId, [0, 1, 2], 'fill');
        $this->assertSame(['created' => 1, 'updated' => 2, 'skipped' => 1], $result);

        $sites = $pdo->prepare('SELECT name, latitude, country, notes FROM dive_sites WHERE account_id = ? ORDER BY name');
        $sites->execute([$accountId]);
        $byName = array_column($sites->fetchAll(), null, 'name');
        $this->assertCount(3, $byName);
        $this->assertSame('Mozambique', $byName['Anchor Reef']['country'], 'Blank fields are filled in.');
        $this->assertSame('-26.850000', $byName['Anchor Reef']['latitude']);
        $this->assertSame('mine', $byName['Old Pin']['notes'], 'Existing values are never overwritten.');
        $this->assertArrayHasKey('Brand new', $byName);

        $this->assertNull(DiveSiteImportService::preview($token, $accountId), 'The stage is removed after commit.');
    }
}
