<?php

declare(strict_types=1);

/**
 * CLI Helper: Rotate Admin Password & Kick All Existing Sessions Safely
 * Usage on hosting:
 *   php deploy/rotate-admin-password.php "PasswordBaruKuat#2026!" [email_admin_baru@domain.com]
 * Or generate a cryptographically random 18-char password automatically:
 *   php deploy/rotate-admin-password.php --random
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

use AmbonAI\Database;
use AmbonAI\Services\SecurityService;

$arg1 = (string) ($argv[1] ?? '');
$arg2 = trim((string) ($argv[2] ?? ''));

if ($arg1 === '' || $arg1 === '--help' || $arg1 === '-h') {
    echo "Pemakaian:\n";
    echo "  php deploy/rotate-admin-password.php --random [email_baru@domain.com]\n";
    echo "  php deploy/rotate-admin-password.php \"PasswordKuat#2026!\" [email_baru@domain.com]\n";
    exit(1);
}

if ($arg1 === '--random') {
    $sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789', '!@#$%&*?'];
    $all = implode('', $sets);
    $chars = [];
    foreach ($sets as $set) {
        $chars[] = $set[random_int(0, strlen($set) - 1)];
    }
    for ($i = count($chars); $i < 18; $i++) {
        $chars[] = $all[random_int(0, strlen($all) - 1)];
    }
    for ($i = count($chars) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
    }
    $newPassword = implode('', $chars);
} else {
    $newPassword = $arg1;
    $check = SecurityService::validateStrongPassword($newPassword);
    if (! ($check['ok'] ?? false)) {
        fwrite(STDERR, 'ERROR: ' . $check['message'] . "\n");
        exit(2);
    }
}

$pdo = Database::pdo();
$admin = $pdo->query("SELECT * FROM users WHERE role = 'admin' ORDER BY id ASC LIMIT 1")->fetch();
if (! $admin) {
    fwrite(STDERR, "ERROR: Akun admin tidak ditemukan di database.\n");
    exit(3);
}

$newEmail = ($arg2 !== '' && filter_var($arg2, FILTER_VALIDATE_EMAIL)) ? strtolower($arg2) : (string) $admin['email'];
$nextVer = (int) ($admin['session_version'] ?? 1) + 1;

$pdo->prepare('UPDATE users SET email = ?, password_hash = ?, session_version = ? WHERE id = ?')
    ->execute([$newEmail, SecurityService::hashPassword($newPassword), $nextVer, (int) $admin['id']]);

echo "==========================================================\n";
echo " PASSWORD ADMIN AMBON CREATIVE BERHASIL DIGANTI (AMAN)\n";
echo "==========================================================\n";
echo " Email Admin    : {$newEmail}\n";
echo " Password Baru  : {$newPassword}\n";
echo " Sesi Lama      : Semua perangkat lama otomatis logout\n";
echo "==========================================================\n";
echo "Simpan password di atas di tempat aman dan JANGAN dibagikan.\n";
