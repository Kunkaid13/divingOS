<?php

declare(strict_types=1);

namespace DivingOS\Core\Auth;

/**
 * Thrown by AuthService::login() when the credentials are correct but the
 * account's email hasn't been verified yet — a distinct type (not just an
 * AuthException message) so AuthController can offer a "resend the link"
 * action specifically for this case, without string-matching the message.
 */
final class UnverifiedEmailException extends AuthException
{
}
