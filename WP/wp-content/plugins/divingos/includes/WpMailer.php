<?php

declare(strict_types=1);

namespace DivingOS\WordPress;

use DivingOS\Core\Mail\MailerInterface;

/** Sends divingOS mail through wp_mail(), so any WP SMTP plugin/config applies. */
final class WpMailer implements MailerInterface
{
    public function send(string $to, string $subject, string $body): void
    {
        if (!wp_mail($to, $subject, $body)) {
            error_log('[divingos] wp_mail() failed for "' . $subject . '" to ' . $to);
        }
    }
}
