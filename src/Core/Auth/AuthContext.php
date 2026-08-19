<?php

declare(strict_types=1);

namespace DivingOS\Core\Auth;

use DivingOS\Core\Accounts\AccountService;
use DivingOS\Core\Http\Request;

/**
 * Resolves the current user (session first, then JWT bearer token) once per
 * request and attaches it to the Request before routing, so controllers and
 * middleware never touch $_SESSION or the Authorization header directly.
 */
final class AuthContext
{
    public static function resolve(Request $request): void
    {
        $user = AuthService::userFromSession();

        if ($user === null) {
            $token = $request->bearerToken();
            if ($token !== null) {
                $user = AuthService::userFromJwt($token);
            }
        }

        if ($user === null) {
            return;
        }

        $request->user = $user;

        $primaryAccount = AccountService::getPrimaryAccountForUser((int) $user['id']);
        $request->accountId = $primaryAccount['account_id'] ?? null;
    }
}
