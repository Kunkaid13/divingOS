<?php

declare(strict_types=1);

namespace DivingOS\Core\Mail;

use DivingOS\Core\Support\Config;
use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Real SMTP delivery — the concrete implementation MailerInterface's own
 * doc comment anticipated since Stage 1 ("a real SmtpMailer can be added
 * later purely via Mailer::driver()'s config check"). Works with any
 * standard SMTP account, including a plain cPanel-hosted mailbox — no
 * separate third-party service required. Config lives in
 * config/services.php ('mail'), env-driven like every other provider
 * (Maps/Weather/Tides).
 *
 * Throws on failure rather than swallowing it — a verification/reset email
 * that silently fails to send is worse than one whose failure the caller
 * (and storage/logs/app.log, via index.php's own catch block) can see.
 */
final class SmtpMailer implements MailerInterface
{
    public function send(string $to, string $subject, string $body): void
    {
        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host = (string) Config::get('services.mail.host', '');
            $mail->SMTPAuth = true;
            $mail->Username = (string) Config::get('services.mail.username', '');
            $mail->Password = (string) Config::get('services.mail.password', '');
            $mail->Port = (int) Config::get('services.mail.port', 587);

            $encryption = (string) Config::get('services.mail.encryption', 'tls');
            if ($encryption !== '') {
                $mail->SMTPSecure = $encryption;
            } else {
                $mail->SMTPAutoTLS = false;
            }

            $mail->setFrom(
                (string) Config::get('services.mail.from_address', 'noreply@localhost'),
                (string) Config::get('services.mail.from_name', 'divingOS')
            );
            $mail->addAddress($to);

            $mail->Subject = $subject;
            $mail->Body = $body;
            $mail->isHTML(false);

            $mail->send();
        } catch (PHPMailerException $e) {
            throw new \RuntimeException('Could not send email to ' . $to . ': ' . $mail->ErrorInfo, 0, $e);
        }
    }
}
