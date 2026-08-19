<?php

declare(strict_types=1);

namespace DivingOS\Core\Mail;

use DivingOS\Core\Support\Env;

final class Mailer
{
    public static function driver(): MailerInterface
    {
        return match (Env::get('MAIL_DRIVER', 'log')) {
            default => new LogMailer(),
        };
    }
}
