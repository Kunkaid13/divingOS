<?php

declare(strict_types=1);

namespace DivingOS\Core\Http;

/**
 * Static accessor for the current request, set once in public/index.php
 * after routing. Lets shared views (nav/layout) read the logged-in user
 * without every controller having to pass it through explicitly.
 */
final class CurrentRequest
{
    private static ?Request $request = null;

    public static function set(Request $request): void
    {
        self::$request = $request;
    }

    public static function user(): ?array
    {
        return self::$request?->user;
    }

    public static function accountId(): ?int
    {
        return self::$request?->accountId;
    }

    public static function isAuthenticated(): bool
    {
        return self::$request?->user !== null;
    }
}
