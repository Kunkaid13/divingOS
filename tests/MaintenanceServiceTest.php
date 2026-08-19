<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Modules\Equipment\MaintenanceService;
use PHPUnit\Framework\TestCase;

final class MaintenanceServiceTest extends TestCase
{
    public function test_no_record_yields_no_service_record(): void
    {
        $this->assertSame('No service record', MaintenanceService::dueStatusFor(null)['label']);
    }

    public function test_past_due_date_is_overdue(): void
    {
        $yesterday = (new \DateTimeImmutable('yesterday'))->format('Y-m-d');
        $this->assertSame('Overdue', MaintenanceService::dueStatusFor($yesterday)['label']);
    }

    public function test_due_within_30_days_is_due_soon(): void
    {
        $soon = (new \DateTimeImmutable('+10 days'))->format('Y-m-d');
        $this->assertSame('Due soon', MaintenanceService::dueStatusFor($soon)['label']);
    }

    public function test_due_beyond_30_days_is_up_to_date(): void
    {
        $later = (new \DateTimeImmutable('+90 days'))->format('Y-m-d');
        $this->assertSame('Up to date', MaintenanceService::dueStatusFor($later)['label']);
    }

    public function test_due_today_counts_as_overdue_boundary_is_due_soon(): void
    {
        $today = (new \DateTimeImmutable('today'))->format('Y-m-d');
        // 0 days out is within the "due soon" window (<=30), not overdue.
        $this->assertSame('Due soon', MaintenanceService::dueStatusFor($today)['label']);
    }
}
