<?php

declare(strict_types=1);

namespace DivingOS\Core\Auth;

final class Csrf
{
    private static ?\Closure $tokenHandler = null;
    private static ?\Closure $verifyHandler = null;

    /**
     * Replace the $_SESSION-backed token with a host platform's own CSRF
     * mechanism (the WordPress plugin uses wp nonces, since WP runs without
     * PHP sessions).
     */
    public static function useHandlers(callable $token, callable $verify): void
    {
        self::$tokenHandler = \Closure::fromCallable($token);
        self::$verifyHandler = \Closure::fromCallable($verify);
    }

    public static function token(): string
    {
        if (self::$tokenHandler !== null) {
            return (string) (self::$tokenHandler)();
        }

        if (empty($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['_csrf'];
    }

    public static function verify(?string $token): bool
    {
        if (self::$verifyHandler !== null) {
            return is_string($token) && (bool) (self::$verifyHandler)($token);
        }

        return is_string($token)
            && isset($_SESSION['_csrf'])
            && is_string($_SESSION['_csrf'])
            && hash_equals($_SESSION['_csrf'], $token);
    }
}
