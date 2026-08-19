<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Support\Units;
use DivingOS\Modules\DiveLog\DiveService;
use PHPUnit\Framework\TestCase;

final class DiveServiceTest extends TestCase
{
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
