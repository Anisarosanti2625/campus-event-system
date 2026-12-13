<?php

declare(strict_types=1);

namespace App\Core;

use InvalidArgumentException;
use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;
use Throwable;

/**
 * Reusable email delivery service backed by PHPMailer.
 *
 * Credentials come from Config/mail.php (environment variables), never from
 * source code. The service throws exceptions on failure so callers can decide
 * how to handle delivery errors.
 */
final class Mailer
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(private array $config)
    {
    }

    public static function fromConfig(): self
    {
        /** @var array<string, mixed> $config */
        $config = require dirname(__DIR__) . '/Config/mail.php';

        return new self($config);
    }

    public function send(string $to, string $subject, string $htmlBody, string $textBody = ''): void
    {
        if (!class_exists(PHPMailer::class)) {
            throw new RuntimeException(
                'PHPMailer belum terpasang. Jalankan "composer install" terlebih dahulu.'
            );
        }

        $to = trim($to);

        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Alamat email tujuan tidak valid.');
        }

        $transport = strtolower(trim((string) ($this->config['transport'] ?? 'smtp')));

        if ($transport !== 'smtp') {
            throw new InvalidArgumentException('Transport email tidak didukung: ' . $transport);
        }

        /** @var array<string, mixed> $from */
        $from = $this->config['from'] ?? [];
        $fromAddress = trim((string) ($from['address'] ?? ''));
        $fromName = trim((string) ($from['name'] ?? ''));

        if (filter_var($fromAddress, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Alamat email pengirim (MAIL_FROM_ADDRESS) tidak valid.');
        }

        /** @var array<string, mixed> $smtp */
        $smtp = $this->config['smtp'] ?? [];
        $host = trim((string) ($smtp['host'] ?? ''));
        $port = (int) ($smtp['port'] ?? 0);
        $username = (string) ($smtp['username'] ?? '');
        $password = (string) ($smtp['password'] ?? '');
        $encryption = strtolower(trim((string) ($smtp['encryption'] ?? '')));
        $timeout = (int) ($smtp['timeout'] ?? 10);
        $debug = (int) ($smtp['debug'] ?? 0);

        if ($host === '' || $port < 1 || $port > 65535) {
            throw new InvalidArgumentException('Konfigurasi SMTP host/port tidak valid.');
        }

        if (!in_array($encryption, ['', 'tls', 'starttls', 'ssl', 'smtps'], true)) {
            throw new InvalidArgumentException('MAIL_ENCRYPTION harus kosong, "tls", atau "ssl".');
        }

        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host = $host;
            $mail->Port = $port;
            $mail->Timeout = max(1, $timeout);
            $mail->SMTPDebug = max(0, $debug);
            $mail->CharSet = 'UTF-8';

            $mail->SMTPAuth = $username !== '';
            if ($mail->SMTPAuth) {
                $mail->Username = $username;
                $mail->Password = $password;
            }

            if ($encryption === 'ssl' || $encryption === 'smtps') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($encryption === 'tls' || $encryption === 'starttls') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            }

            $mail->setFrom($fromAddress, $fromName);
            $mail->addAddress($to);

            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $htmlBody;
            $mail->AltBody = $textBody !== '' ? $textBody : strip_tags($htmlBody);

            $mail->send();
        } catch (PHPMailerException $exception) {
            throw new RuntimeException(
                'Pengiriman email gagal: ' . $mail->ErrorInfo,
                0,
                $exception
            );
        } catch (Throwable $exception) {
            throw new RuntimeException('Pengiriman email gagal: ' . $exception->getMessage(), 0, $exception);
        }
    }
}
