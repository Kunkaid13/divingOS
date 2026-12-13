<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Core\Modules\ModuleRegistry;
use PHPUnit\Framework\TestCase;

final class ModuleRegistryTest extends TestCase
{
    /** @var array<string, string> original statuses, restored after each test */
    private array $original = [];

    protected function setUp(): void
    {
        foreach (['dive.sites', 'maps', 'social.friends', 'social.feed'] as $key) {
            $row = ModuleRegistry::find($key);
            if ($row === null) {
                $this->markTestSkipped("Module {$key} is not seeded.");
            }
            $this->original[$key] = $row['status'];
        }
        // Start from a known state: all four on.
        foreach (array_keys($this->original) as $key) {
            $this->setStatus($key, 'active');
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->original as $key => $status) {
            $this->setStatus($key, $status);
        }
    }

    private function setStatus(string $key, string $status): void
    {
        Connection::pdo()->prepare('UPDATE modules SET status = ? WHERE `key` = ?')->execute([$status, $key]);
    }

    public function testActiveModuleWithActiveDependenciesIsOn(): void
    {
        $this->assertTrue(ModuleRegistry::isActive('maps'));
        $this->assertTrue(ModuleRegistry::isActive('social.feed'));
    }

    public function testDisabledModuleIsOff(): void
    {
        $this->setStatus('social.feed', 'disabled');

        $this->assertFalse(ModuleRegistry::isActive('social.feed'));
        $this->assertTrue(ModuleRegistry::isActive('social.friends'), 'Turning a module off must not affect the modules it depends on.');
    }

    public function testTurningOffADependencyTurnsOffItsDependants(): void
    {
        $this->setStatus('dive.sites', 'disabled');

        $this->assertFalse(ModuleRegistry::isActive('maps'), 'Maps depends on Dive Sites.');
        $this->assertSame('active', ModuleRegistry::find('maps')['status'], 'The dependant keeps its own setting, so it comes back when the dependency does.');
    }

    public function testAccountAccessFollowsGlobalSwitch(): void
    {
        $this->setStatus('social.feed', 'disabled');

        $this->assertFalse(ModuleRegistry::isEnabledForAccount('social.feed', PHP_INT_MAX));
    }

    public function testUnknownModuleIsOff(): void
    {
        $this->assertFalse(ModuleRegistry::isActive('no.such.module'));
    }
}
