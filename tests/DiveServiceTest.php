<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Core\Support\Units;
use DivingOS\Modules\DiveLog\DiveService;
use PHPUnit\Framework\TestCase;

final class DiveServiceTest extends TestCase
{
    private ?int $accountId = null;
    private ?int $userId = null;
    private array $diveIds = [];

    protected function setUp(): void
    {
        $pdo = Connection::pdo();
        $email = 'divetest+' . bin2hex(random_bytes(6)) . '@example.test';
        $pdo->prepare('INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, NOW())')
            ->execute([$email, password_hash('x', PASSWORD_DEFAULT), 'Dive Tester']);
        $this->userId = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO accounts (name, type, owner_user_id, status, created_at) VALUES ('Test Account', 'individual', ?, 'active', NOW())")
            ->execute([$this->userId]);
        $this->accountId = (int) $pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        $pdo = Connection::pdo();
        foreach ($this->diveIds as $id) {
            $pdo->prepare('DELETE FROM dives WHERE id = ?')->execute([$id]);
        }
        $pdo->prepare('DELETE FROM accounts WHERE id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);
    }

    public function test_dive_master_is_a_distinct_field_from_buddy(): void
    {
        $dive = DiveService::create($this->accountId, $this->userId, [
            'dive_date' => '2026-01-01',
            'dive_site_name' => 'Test Site',
            'buddy' => 'Alex Peer',
            'dive_master' => 'Sam Instructor',
        ], 'metric');
        $this->diveIds[] = (int) $dive['id'];

        $this->assertSame('Alex Peer', $dive['buddy']);
        $this->assertSame('Sam Instructor', $dive['dive_master']);

        $found = DiveService::find((int) $dive['id'], $this->accountId);
        $this->assertSame('Sam Instructor', $found['dive_master']);
    }

    public function test_duplicate_dive_number_on_create_is_a_clean_validation_error_not_a_db_crash(): void
    {
        $first = DiveService::create($this->accountId, $this->userId, [
            'dive_number' => 7, 'dive_date' => '2026-01-01', 'dive_site_name' => 'Site A',
        ], 'metric');
        $this->diveIds[] = (int) $first['id'];

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Dive #7 is already used');
        DiveService::create($this->accountId, $this->userId, [
            'dive_number' => 7, 'dive_date' => '2026-01-02', 'dive_site_name' => 'Site B',
        ], 'metric');
    }

    public function test_duplicate_dive_number_on_update_is_a_clean_validation_error_not_a_db_crash(): void
    {
        $first = DiveService::create($this->accountId, $this->userId, [
            'dive_number' => 1, 'dive_date' => '2026-01-01', 'dive_site_name' => 'Site A',
        ], 'metric');
        $this->diveIds[] = (int) $first['id'];
        $second = DiveService::create($this->accountId, $this->userId, [
            'dive_number' => 2, 'dive_date' => '2026-01-02', 'dive_site_name' => 'Site B',
        ], 'metric');
        $this->diveIds[] = (int) $second['id'];

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Dive #1 is already used');
        DiveService::update((int) $second['id'], $this->accountId, $this->userId, [
            'dive_number' => 1, 'dive_date' => '2026-01-02', 'dive_site_name' => 'Site B',
        ], 'metric');
    }

    public function test_re_saving_a_dive_with_its_own_unchanged_number_does_not_false_positive(): void
    {
        $dive = DiveService::create($this->accountId, $this->userId, [
            'dive_number' => 3, 'dive_date' => '2026-01-01', 'dive_site_name' => 'Site A',
        ], 'metric');
        $this->diveIds[] = (int) $dive['id'];

        $updated = DiveService::update((int) $dive['id'], $this->accountId, $this->userId, [
            'dive_number' => 3, 'dive_date' => '2026-01-01', 'dive_site_name' => 'Site A (renamed)',
        ], 'metric');

        $this->assertNotNull($updated);
        $this->assertSame(3, $updated['dive_number']);
    }

    public function test_depth_round_trips_between_metric_and_imperial(): void
    {
        $meters = Units::depthToStorage(60.0, 'imperial'); // 60 ft -> m
        $this->assertEqualsWithDelta(18.3, $meters, 0.01);

        $feet = Units::depthToDisplay($meters, 'imperial');
        $this->assertEqualsWithDelta(60.0, $feet, 0.2); // rounding at 0.1m tolerance
    }

    public function test_metric_values_pass_through_unchanged(): void
    {
        $this->assertSame(18.3, Units::depthToStorage(18.3, 'metric'));
        $this->assertSame(18.3, Units::depthToDisplay(18.3, 'metric'));
    }

    public function test_pressure_conversion(): void
    {
        $bar = Units::pressureToStorage(3000.0, 'imperial'); // psi -> bar
        $this->assertEqualsWithDelta(206.8, $bar, 0.1);
    }

    public function test_temperature_conversion(): void
    {
        $celsius = Units::tempToStorage(75.0, 'imperial'); // °F -> °C
        $this->assertEqualsWithDelta(23.9, $celsius, 0.1);
    }

    public function test_sac_calculation_for_litre_cylinder(): void
    {
        $sac = DiveService::calculateSac([
            'cylinder_unit' => 'liters',
            'cylinder_size' => 12,
            'start_pressure_bar' => 200,
            'end_pressure_bar' => 80,
            'avg_depth_m' => 15,
            'duration_minutes' => 50,
        ]);

        $this->assertEqualsWithDelta(11.52, $sac, 0.01);
    }

    public function test_sac_is_null_for_cuft_cylinders(): void
    {
        $sac = DiveService::calculateSac([
            'cylinder_unit' => 'cuft',
            'cylinder_size' => 80,
            'start_pressure_bar' => 206.8,
            'end_pressure_bar' => 34.5,
            'avg_depth_m' => 13.7,
            'duration_minutes' => 45,
        ]);

        $this->assertNull($sac);
    }

    public function test_sac_is_null_when_data_incomplete(): void
    {
        $sac = DiveService::calculateSac([
            'cylinder_unit' => 'liters',
            'cylinder_size' => 12,
            'start_pressure_bar' => null,
            'end_pressure_bar' => 80,
            'avg_depth_m' => 15,
            'duration_minutes' => 50,
        ]);

        $this->assertNull($sac);
    }
}
