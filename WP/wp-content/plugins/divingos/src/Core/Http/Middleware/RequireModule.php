<?php

declare(strict_types=1);

namespace DivingOS\Core\Http\Middleware;

use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Core\Modules\ModuleRegistry;

/**
 * Gates a route behind module status + entitlement (brief §5: modules must
 * not contain hard-coded subscription logic — access is decided by
 * ModuleRegistry, never inline in a controller). Assumes RequireAuth (or
 * equivalent) already ran, since it needs $request->user/accountId.
 */
final class RequireModule implements Middleware
{
    public function __construct(private string $moduleKey)
    {
    }

    public function handle(Request $request): ?Response
    {
        if (!$request->isAuthenticated()) {
            return $request->isApi()
                ? Response::json(['error' => 'Unauthenticated'], 401)
                : Response::redirect(app_url('login') . '?redirect=' . urlencode($request->path));
        }

        if ($request->accountId === null || !ModuleRegistry::isEnabledForAccount($this->moduleKey, $request->accountId)) {
            return $request->isApi()
                ? Response::json(['error' => 'Module not available'], 403)
                : Response::view('errors/module-off', [
                    'title' => 'Not available',
                    'moduleName' => ModuleRegistry::find($this->moduleKey)['name'] ?? null,
                ], 'layouts/app', 403);
        }

        return null;
    }
}
