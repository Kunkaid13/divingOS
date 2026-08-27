<?php

declare(strict_types=1);

namespace DivingOS\Core\Mail;

/** Dev-mode mailer: writes to storage/logs/mail.log instead of sending. */
final class LogMailer implements MailerInterface
{
    public function send(string $to, string $subject, string $body): void
    {
        $line = sprintf(
            "[%s] To: %s | Subject: %s\n%s\n%s\n\n",
            date('c'),
            $to,
            $subject,
            $body,
            str_repeat('-', 60)
        );

        file_put_contents(dirname(__DIR__, 3) . '/storage/logs/mail.log', $line, FILE_APPEND | LOCK_EX);
    }
}
