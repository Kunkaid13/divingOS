<?php

declare(strict_types=1);

namespace DivingOS\Core\Auth;

// Not final: UnverifiedEmailException extends this so every existing
// `catch (AuthException $e)` handler (API controllers included) keeps
// catching it as a normal auth failure, while callers that care about the
// distinction (AuthController::login()) can catch the subtype specifically.
class AuthException extends \RuntimeException
{
}
