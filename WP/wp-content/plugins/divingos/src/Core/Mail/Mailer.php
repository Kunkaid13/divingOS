<?php

declare(strict_types=1);

namespace DivingOS\Core\Mail;

use DivingOS\Core\Support\Config;

final class Mailer
{
    private static ?MailerInterface $override = null;

    /** Force a specific driver (e.g. the WordPress plugin's wp_mail() adapter). */
    public static function swap(?MailerInterface $mailer): void
    {
        self::$override = $mailer;
    }

    public static function driver(): MailerInterface
    {
        if (self::$override !== null) {
            return self::$override;
        }

        return match (Config::get('services.mail.driver', 'log')) {
            'smtp' => new SmtpMailer(),
            default => new LogMailer(),
        };
    }
}
