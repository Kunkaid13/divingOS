<?php

declare(strict_types=1);

namespace DivingOS\Core\Permissions;

/**
 * Role -> capability map (brief §4: permissions must be enforced
 * server-side, never trusted from the UI alone). Extend this list as each
 * module ships rather than hard-coding checks inline in controllers.
 *
 * `platform_admin` / `support_admin` are evaluated against users.is_platform_admin
 * (a user-level flag), independent of account membership — see
 * PermissionService::userCan().
 */
final class Capabilities
{
    public const MAP = [
        'user' => [
            'profile.manage',
        ],
        'account_admin' => [
            'profile.manage',
            'account.manage',
            'account.manage_members',
        ],
        'staff' => [
            'profile.manage',
            'account.manage_members',
        ],
        'instructor' => [
            'profile.manage',
        ],
        'platform_admin' => [
            'admin.access',
            'admin.manage_users',
            'admin.manage_accounts',
            'admin.manage_modules',
            'admin.manage_flags',
            'admin.view_audit_log',
        ],
        'support_admin' => [
            'admin.access',
            'admin.view_audit_log',
        ],
    ];
}
