<?php

declare(strict_types=1);

/**
 * CLI Helper: Set security alert email & send a live test notification.
 * Usage: php deploy/set-security-alert.php podcast.m4luku@gmail.com
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

use AmbonAI\Helpers;
use AmbonAI\Services\SecurityService;

$email = strtolower(trim((string) ($argv[1] ?? 'podcast.m4luku@gmail.com')));
if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Email tidak valid: {$email}\n");
    exit(1);
}

Helpers::setSetting('security_alert_email', $email);
Helpers::setSetting('security_alert_on_new_ip', '1');

$sent = SecurityService::dispatchExternalAlert(
    'security_alert_activated',
    'info',
    $email,
    'Notifikasi keamanan Ambon Creative berhasil diaktifkan untuk email ' . $email . '. Setiap percobaan login ilegal, brute-force, atau login Admin dari IP baru akan langsung dikirim ke email ini.',
    '127.0.0.1',
    'CLI Setup',
    gmdate('Y-m-d H:i:s')
);

echo "Email notifikasi keamanan disetel ke: {$email}\n";
echo 'Status kirim email tes: ' . ($sent ? "TERKIRIM (cek Inbox / Spam Gmail Anda)\n" : "Tersimpan di database (cek pengaturan mail server)\n");
