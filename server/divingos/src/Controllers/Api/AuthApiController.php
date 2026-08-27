<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Api;

use DivingOS\Core\Auth\AuthException;
use DivingOS\Core\Auth\AuthService;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;

/**
 * Token-based login for JS fetch() and the future Android client — the
 * same AuthService the session-based web login uses (brief §22: Android
 * must use the same API).
 */
final class AuthApiController
{
    public function login(Request $request): Response
    {
        try {
            $result = AuthService::login((string) $request->input('email', ''), (string) $request->input('password', ''));
        } catch (AuthException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }

        return Response::json($result);
    }
}
