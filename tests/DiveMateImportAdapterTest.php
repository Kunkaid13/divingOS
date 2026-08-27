<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Services\Import\DiveMateImportAdapter;
use PHPUnit\Framework\TestCase;

final class DiveMateImportAdapterTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/divemate_test_' . bin2hex(random_bytes(6));
        mkdir($this->dir);

        $db = new \PDO('sqlite:' . $this->dir . '/Test.ddb');
        $db->exec('CREATE TABLE Place (ID INTEGER, Country TEXT, Place TEXT, Lat TEXT, Lon TEXT, Water INTEGER, Region TEXT, UUID TEXT)');
        $db->exec('CREATE TABLE Logbook (ID INTEGER, Number INTEGER, Divedate TEXT, Entrytime TEXT, Divetime REAL, Depth REAL, DepthAvg REAL,
            Watertemp REAL, Airtemp REAL, PresS REAL, PresE REAL, Tanksize REAL, Buddy TEXT, Divemaster TEXT, Comments TEXT, Computer TEXT, PlaceID INTEGER, UUID TEXT)');
        $db->exec('CREATE TABLE Pictures (ID INTEGER, LogID INTEGER, Path TEXT)');

        // A real ocean site (Water=1) and a landlocked one (Water=2), matching a real DiveMate export's coding.
        $db->exec("INSERT INTO Place VALUES (1, 'Egypt', 'Sha''ab Samadai', '24°50''25.61\"N', '35°04''28.96\"E', 1, '', 'place-uuid-1')");
        $db->exec("INSERT INTO Place VALUES (2, 'South Africa', 'Bass Lake', '28°04''0.41\"S', '26°30''32.01\"E', 2, 'Freshwater', 'place-uuid-2')");

        // Dive master only -> should infer role=dive_master.
        $db->exec("INSERT INTO Logbook VALUES (1, 10, '2026-01-01', '09:00:00', 45.0, 18.5, 12.3, 24.0, 30.0, 200.0, 80.0, 12.0, '', 'Max', 'Great dive', 'Suunto', 2, 'dive-uuid-1')");
        // Buddy only -> should infer role=buddy.
        $db->exec("INSERT INTO Logbook VALUES (2, 11, '2026-01-02', '10:00:00', 50.0, 20.0, 15.0, 25.0, 31.0, 210.0, 90.0, 12.0, 'Alex Peer', '', 'Notes here', 'Suunto', 1, 'dive-uuid-2')");
        // Neither buddy nor dive master -> no role should be inferred.
        $db->exec("INSERT INTO Logbook VALUES (3, 12, '2026-01-03', '11:00:00', 40.0, 15.0, 10.0, 23.0, 29.0, 0.0, 0.0, 0.0, '', '', '', '', 0, 'dive-uuid-3')");

        $db->exec("INSERT INTO Pictures VALUES (1, 1, '/storage/Signature_260101090000.png')");
        $db->exec("INSERT INTO Pictures VALUES (2, 2, '/storage/Signature_260102100000.png')");
        file_put_contents($this->dir . '/Signature_260101090000.png', 'fake-png-bytes');
        file_put_contents($this->dir . '/Signature_260102100000.png', 'fake-png-bytes');
        unset($db);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') as $f) {
            unlink($f);
        }
        rmdir($this->dir);
    }

    public function test_supports_a_directory_containing_a_ddb_file(): void
    {
        $adapter = new DiveMateImportAdapter();
        $this->assertTrue($adapter->supports($this->dir));

        $emptyDir = sys_get_temp_dir() . '/empty_' . bin2hex(random_bytes(4));
        mkdir($emptyDir);
        $this->assertFalse($adapter->supports($emptyDir));
        rmdir($emptyDir);
    }

    public function test_parses_sites_with_water_body_type_and_decimal_coordinates(): void
    {
        $parsed = (new DiveMateImportAdapter())->parse($this->dir);

        $ocean = $parsed['sites']['1'];
        $this->assertSame('Ocean', $ocean['water_body_type']);
        $this->assertEqualsWithDelta(24.8404, $ocean['latitude'], 0.001);
        $this->assertEqualsWithDelta(35.0747, $ocean['longitude'], 0.001);

        $landlocked = $parsed['sites']['2'];
        $this->assertSame('Landlocked', $landlocked['water_body_type']);
        $this->assertLessThan(0, $landlocked['latitude']); // "S" hemisphere -> negative
    }

    public function test_parses_dives_with_metric_fields_intact(): void
    {
        $parsed = (new DiveMateImportAdapter())->parse($this->dir);
        $dive = $parsed['dives'][0];

        $this->assertSame('dive-uuid-1', $dive['external_uuid']);
        $this->assertSame('2026-01-01', $dive['dive_date']);
        $this->assertSame(45, $dive['duration_minutes']);
        $this->assertSame(18.5, $dive['max_depth_m']);
        $this->assertSame('liters', $dive['cylinder_unit']);
        $this->assertSame('2', $dive['site_key']);
    }

    public function test_infers_signature_role_from_whichever_of_buddy_or_divemaster_is_filled(): void
    {
        $parsed = (new DiveMateImportAdapter())->parse($this->dir);
        $dives = $parsed['dives'];

        $this->assertSame('dive_master', $dives[0]['signature_role']);
        $this->assertSame('Max', $dives[0]['signature_signer_name']);

        $this->assertSame('buddy', $dives[1]['signature_role']);
        $this->assertSame('Alex Peer', $dives[1]['signature_signer_name']);

        // No buddy/dive master filled and no signature picture -> no role, no file.
        $this->assertNull($dives[2]['signature_role']);
        $this->assertNull($dives[2]['signature_file']);
    }
}
