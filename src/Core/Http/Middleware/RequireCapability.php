<?php

declare(strict_types=1);

namespace DivingOS\Core\Http\Middleware;

use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Core\Permissions\PermissionService;

/**
 * Server-side capability check (brief §4: "Do not rely on hard-coded UI
 * restrictions alone"). Route registration passes the capability string,
 * e.g. [RequireCapability::class, 'account.manage_members'].
 */
final class RequireCapability implements Middleware
{
    public function __construct(private string $capability)
    {
    }

    public function handle(Request $request): ?Response
    {
        if (!$request->isAuthenticated()) {
            return $request->isApi()
                ? Response::json(['error' => 'Unauthenticated'], 401)
                : Response::redirect(app_url('login') . '?redirect=' . urlencode($request->path));
        }

        if (!PermissionService::userCan($request->user, $request->accountId, $this->capability)) {
            return $request->isApi()
                ? Response::json(['error' => 'Forbidden'], 403)
                : Response::html('Forbidden', 403);
        }

        return null;
    }
}
