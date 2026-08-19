<?php

declare(strict_types=1);

namespace DivingOS\Core\Mail;

/**
 * Replaceable mail provider (same adapter pattern as Maps/Weather/Tides).
 * Stage 1 ships only LogMailer (writes to storage/logs/mail.log); a real
 * SmtpMailer can be added later purely via Mailer::driver()'s config check.
 */
interface MailerInterface
{
    public function send(string $to, string $subject, string $body): void;
}
