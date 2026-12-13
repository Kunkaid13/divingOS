<?php

declare(strict_types=1);

namespace DivingOS\Core\Http\Middleware;

use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;

final class RequireAuth implements Middleware
{
    public function handle(Request $request): ?Response
    {
        if ($request->isAuthenticated()) {
            return null;
        }

        if ($request->isApi()) {
            return Response::json(['error' => 'Unauthenticated'], 401);
        }

        return Response::redirect(app_url('login') . '?redirect=' . urlencode($request->path));
    }
}
