<?php

declare(strict_types=1);

namespace DivingOS\Core\Mail;

use DivingOS\Core\Support\Config;

final class Mailer
{
    public static function driver(): MailerInterface
    {
        return match (Config::get('services.mail.driver', 'log')) {
            'smtp' => new SmtpMailer(),
            default => new LogMailer(),
        };
    }
}
