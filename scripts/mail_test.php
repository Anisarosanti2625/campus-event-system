<?php

declare(strict_types=1);

/**
 * Kirim email percobaan melalui konfigurasi SMTP aktif.
 *
 * Pemakaian (dari root proyek):
 *   php scripts/mail_test.php
 *   php scripts/mail_test.php --to=alamat@contoh.test
 *
 * Default mengarah ke Mailpit (127.0.0.1:1025), jadi email akan tertangkap
 * oleh mail catcher lokal tanpa mengirim ke alamat sungguhan.
 */

require_once dirname(__DIR__) . '/Core/autoload.php';

$vendorAutoload = dirname(__DIR__) . '/vendor/autoload.php';

if (!is_file($vendorAutoload)) {
    fwrite(STDERR, "PHPMailer belum terpasang. Jalankan \"composer install\" terlebih dahulu.\n");
    exit(1);
}

require_once $vendorAutoload;

use App\Core\Env;
use App\Core\Mailer;

$root = dirname(__DIR__);

Env::load($root . '/.env');

/** @var array<string, mixed> $appConfig */
$appConfig = require $root . '/Config/app.php';
date_default_timezone_set((string) ($appConfig['timezone'] ?? 'UTC'));

/** @var array<string, mixed> $config */
$config = require $root . '/Config/mail.php';

$to = '';

foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--to=')) {
        $to = trim(substr($argument, 5));
    }
}

if ($to === '') {
    $to = (string) ($config['test']['to'] ?? '');
}

if ($to === '') {
    $to = 'test@campus.test';
}

/** @var array<string, mixed> $smtp */
$smtp = is_array($config['smtp'] ?? null) ? $config['smtp'] : [];
$host = (string) ($smtp['host'] ?? '');
$port = (int) ($smtp['port'] ?? 0);
$auth = (string) ($smtp['username'] ?? '') !== '' ? 'ya' : 'tidak';

$timestamp = date('Y-m-d H:i:s');
$subject = '[CampusEvent] Uji Email - ' . $timestamp;
$htmlBody = '<h2>Uji pengiriman email CampusEvent</h2>'
    . '<p>Pesan ini dikirim oleh <code>scripts/mail_test.php</code> pada ' . $timestamp . '.</p>'
    . '<p>Jika pesan ini terlihat di Mailpit, konfigurasi SMTP lokal berfungsi.</p>';
$textBody = "Uji pengiriman email CampusEvent\n"
    . "Waktu: {$timestamp}\n"
    . "Dikirim oleh scripts/mail_test.php\n";

echo "SMTP   : {$host}:{$port} (auth={$auth})\n";
echo "Tujuan : {$to}\n";

try {
    (new Mailer($config))->send($to, $subject, $htmlBody, $textBody);

    echo "Subject: {$subject}\n";
    echo "STATUS : TERKIRIM\n";
    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, "STATUS : GAGAL\n");
    fwrite(STDERR, 'ERROR  : ' . $exception->getMessage() . "\n");
    exit(1);
}
