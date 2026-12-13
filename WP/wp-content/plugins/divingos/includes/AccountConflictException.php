<?php

declare(strict_types=1);

namespace DivingOS\WordPress;

/** A user-facing problem linking a WP user to a divingOS user — its message is safe to display. */
final class AccountConflictException extends \RuntimeException
{
}
