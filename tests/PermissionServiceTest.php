<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Permissions\PermissionService;
use PHPUnit\Framework\TestCase;

final class PermissionServiceTest extends TestCase
{
    public function test_platform_admin_has_admin_capabilities(): void
    {
        $user = ['id' => 0, 'is_platform_admin' => true];

        $this->assertTrue(PermissionService::userCan($user, null, 'admin.access'));
    }

    public function test_platform_admin_does_not_get_unrelated_capabilities(): void
    {
        $user = ['id' => 0, 'is_platform_admin' => true];

        $this->assertFalse(PermissionService::userCan($user, null, 'not.a.real.capability'));
    }

    public function test_null_user_is_always_denied(): void
    {
        $this->assertFalse(PermissionService::userCan(null, 1, 'profile.manage'));
    }

    public function test_non_admin_without_account_context_is_denied(): void
    {
        $user = ['id' => 0, 'is_platform_admin' => false];

        $this->assertFalse(PermissionService::userCan($user, null, 'profile.manage'));
    }
}
