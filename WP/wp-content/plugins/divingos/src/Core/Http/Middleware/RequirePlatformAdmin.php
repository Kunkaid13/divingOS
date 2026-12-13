<?php

declare(strict_types=1);

namespace DivingOS\Core\Http\Middleware;

use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;

/**
 * Gates /admin/*. Platform Admin is a user-level flag (users.is_platform_admin),
 * independent of any account membership/role — see Core\Permissions\Capabilities.
 */
final class RequirePlatformAdmin implements Middleware
{
    public function handle(Request $request): ?Response
    {
        if (!$request->isAuthenticated()) {
            return $request->isApi()
                ? Response::json(['error' => 'Unauthenticated'], 401)
                : Response::redirect(app_url('login') . '?redirect=' . urlencode($request->path));
        }

        if (empty($request->user['is_platform_admin'])) {
            return $request->isApi()
                ? Response::json(['error' => 'Forbidden'], 403)
                : Response::html('Forbidden', 403);
        }

        return null;
    }
}
