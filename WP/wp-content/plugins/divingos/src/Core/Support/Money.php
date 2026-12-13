<?php

declare(strict_types=1);

namespace DivingOS\Core\Support;

/** No currency conversion anywhere in the app — this only formats an already-stored amount with the account owner's currency preference as a label. */
final class Money
{
    public static function format(null|int|float|string $amount, string $currencyCode): ?string
    {
        if ($amount === null || $amount === '') {
            return null;
        }

        return number_format((float) $amount, 2) . ' ' . $currencyCode;
    }
}
