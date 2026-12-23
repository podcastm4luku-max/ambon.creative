<?php

declare(strict_types=1);

namespace AmbonAI\Services;

use AmbonAI\Database;
use AmbonAI\Helpers;

class SecurityService
{
    public static function clientIp(): string
    {
        // Prefer Cloudflare connecting IP when proxied, then standard REMOTE_ADDR
        $candidates = [
            $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '',
            $_SERVER['REMOTE_ADDR'] ?? '',
        ];
        foreach ($candidates as $ip) {
            $ip = trim((string) $ip);
            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }

        return '0.0.0.0';
    }

    public static function userAgent(): string
    {
        return substr(trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown')), 0, 240);
    }

    public static function sendSecurityHeaders(): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }
        @header_remove('X-Powered-By');
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
        header('X-XSS-Protection: 1; mode=block');

        $isHttps = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        if ($isHttps) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }

    public static function isIpBlocked(?string $ip = null): ?array
    {
        $ip = $ip ?: self::clientIp();
        $stmt = Database::pdo()->prepare('SELECT * FROM blocked_ips WHERE ip_address = ? LIMIT 1');
        $stmt->execute([$ip]);
        $row = $stmt->fetch();
        if (! $row) {
            return null;
        }
        if (! empty($row['expires_at']) && strtotime((string) $row['expires_at'] . ' UTC') <= time()) {
            Database::pdo()->prepare('DELETE FROM blocked_ips WHERE id = ?')->execute([(int) $row['id']]);
            return null;
        }

        return $row;
    }

    public static function blockIp(string $ip, string $reason, ?int $minutes = null): void
    {
        $ip = trim($ip);
        if ($ip === '' || ! filter_var($ip, FILTER_VALIDATE_IP)) {
            return;
        }
        $now = gmdate('Y-m-d H:i:s');
        $expiresAt = $minutes !== null ? gmdate('Y-m-d H:i:s', time() + max(60, $minutes * 60)) : null;
        $pdo = Database::pdo();
        $check = $pdo->prepare('SELECT id FROM blocked_ips WHERE ip_address = ?');
        $check->execute([$ip]);
        if ($row = $check->fetch()) {
            $pdo->prepare('UPDATE blocked_ips SET reason = ?, expires_at = ?, created_at = ? WHERE id = ?')
                ->execute([$reason, $expiresAt, $now, (int) $row['id']]);
        } else {
            $pdo->prepare('INSERT INTO blocked_ips (ip_address, reason, expires_at, created_at) VALUES (?, ?, ?, ?)')
                ->execute([$ip, $reason, $expiresAt, $now]);
        }
    }

    public static function unblockIp(string $ip): void
    {
        Database::pdo()->prepare('DELETE FROM blocked_ips WHERE ip_address = ?')->execute([trim($ip)]);
    }

    public static function checkLoginRateLimit(string $identity): array
    {
        $ip = self::clientIp();
        $blocked = self::isIpBlocked($ip);
        if ($blocked) {
            $until = ! empty($blocked['expires_at'])
                ? ' hingga ' . $blocked['expires_at'] . ' UTC'
                : ' secara permanen oleh Admin';
            return [
                'allowed' => false,
                'message' => 'Akses login dari IP Anda (' . $ip . ') diblokir' . $until . ' karena aktivitas mencurigakan.',
            ];
        }

        $maxAttempts = max(3, min(20, (int) Helpers::setting('security_max_attempts', '5')));
        $lockMins = max(5, min(1440, (int) Helpers::setting('security_lockout_minutes', '15')));
        $since = gmdate('Y-m-d H:i:s', time() - ($lockMins * 60));

        $stmt = Database::pdo()->prepare(
            "SELECT COUNT(*) FROM security_events
             WHERE event_type = 'failed_login'
               AND (ip_address = ? OR LOWER(target_identity) = LOWER(?))
               AND created_at >= ?"
        );
        $stmt->execute([$ip, trim($identity), $since]);
        $fails = (int) $stmt->fetchColumn();

        if ($fails >= $maxAttempts) {
            self::blockIp($ip, "Auto-lockout brute-force ({$fails}x gagal login dalam {$lockMins} menit)", $lockMins);
            self::logAndAlert(
                'brute_force_lockout',
                'critical',
                $identity,
                "IP {$ip} diblokir otomatis selama {$lockMins} menit setelah {$fails} percobaan login gagal beruntun.",
                null,
                true
            );

            return [
                'allowed' => false,
                'message' => "Terlalu banyak percobaan login gagal ({$fails}x). IP Anda dikunci otomatis selama {$lockMins} menit demi keamanan.",
            ];
        }

        return ['allowed' => true, 'remaining' => max(1, $maxAttempts - $fails)];
    }

    public static function recordFailedLogin(string $identity, bool $targetsAdmin = false): void
    {
        $ip = self::clientIp();
        $severity = $targetsAdmin ? 'high' : 'medium';
        $detail = $targetsAdmin
            ? "Percobaan login ilegal GAGAL ke akun ADMIN ({$identity}) dari IP {$ip}."
            : "Percobaan login gagal untuk akun ({$identity}) dari IP {$ip}.";

        // Alert immediately if targeting admin account, or on every 3rd failed attempt from same IP
        $since = gmdate('Y-m-d H:i:s', time() - 900);
        $stmt = Database::pdo()->prepare(
            "SELECT COUNT(*) FROM security_events WHERE event_type = 'failed_login' AND ip_address = ? AND created_at >= ?"
        );
        $stmt->execute([$ip, $since]);
        $recentFails = (int) $stmt->fetchColumn() + 1;
        $shouldNotify = $targetsAdmin || ($recentFails >= 3);

        self::logAndAlert('failed_login', $severity, $identity, $detail, null, $shouldNotify);
    }

    public static function recordSuccessfulLogin(array $user, string $via = 'password'): void
    {
        $pdo = Database::pdo();
        $ip = self::clientIp();
        $now = gmdate('Y-m-d H:i:s');
        $prevIp = trim((string) ($user['last_login_ip'] ?? ''));
        $isAdmin = (($user['role'] ?? '') === 'admin');
        $isNewIp = ($prevIp !== '' && $prevIp !== $ip);

        $pdo->prepare('UPDATE users SET last_login_ip = ?, last_login_at = ? WHERE id = ?')
            ->execute([$ip, $now, (int) $user['id']]);

        $alertNewIp = Helpers::setting('security_alert_on_new_ip', '1') === '1';

        if ($isAdmin && $isNewIp && $alertNewIp) {
            self::logAndAlert(
                'admin_login_new_ip',
                'high',
                (string) $user['email'],
                "PERINGATAN: Akun ADMIN ({$user['email']}) baru saja LOGIN via {$via} dari IP BARU {$ip} (IP sebelumnya: {$prevIp}). Jika bukan Anda, segera ganti password & keluarkan semua sesi!",
                (int) $user['id'],
                true
            );
        } elseif ($isAdmin) {
            self::logAndAlert(
                'admin_login_ok',
                'info',
                (string) $user['email'],
                "Login Admin berhasil ({$user['email']}) via {$via} dari IP {$ip}.",
                (int) $user['id'],
                false
            );
        }
    }

    public static function recordUnauthorizedAdminAccess(?array $user, string $uriPath): void
    {
        $ip = self::clientIp();
        $who = $user ? ($user['email'] . ' [role:' . ($user['role'] ?? 'user') . ']') : 'Guest/Anonim';
        self::logAndAlert(
            'unauthorized_admin_access',
            'high',
            $who,
            "Akses ILEGAL ke halaman Admin ({$uriPath}) oleh {$who} dari IP {$ip}.",
            $user ? (int) $user['id'] : null,
            true
        );
    }

    public static function detectSuspiciousRequest(string $uriPath): bool
    {
        $lowerUri = strtolower($uriPath);
        $query = strtolower((string) ($_SERVER['QUERY_STRING'] ?? ''));

        $badPaths = [
            '/.env', '/.git', '/wp-login', '/wp-admin', '/xmlrpc.php',
            '/phpmyadmin', '/pma', '/adminer', '/config.php', '/shell.php',
            '/eval-stdin.php', '/vendor/phpunit', '/actuator', '/.well-known/security',
        ];
        $matched = '';
        foreach ($badPaths as $bp) {
            if (str_contains($lowerUri, $bp)) {
                $matched = "Probe path berbahaya ({$uriPath})";
                break;
            }
        }

        if ($matched === '' && $query !== '') {
            if (preg_match('/(union\s+select|information_schema|<script|javascript:|base64_decode|\.\.\/|\.\.\\\\|etc\/passwd|sleep\(\d+\)|benchmark\()/i', urldecode($query))) {
                $matched = "Indikasi serangan SQLi/XSS/LFI pada query string ({$uriPath})";
            }
        }

        if ($matched === '') {
            return false;
        }

        $ip = self::clientIp();
        // Auto-block repeat scanners after 3 suspicious probes in 15 min
        $since = gmdate('Y-m-d H:i:s', time() - 900);
        $stmt = Database::pdo()->prepare(
            "SELECT COUNT(*) FROM security_events WHERE event_type = 'suspicious_probe' AND ip_address = ? AND created_at >= ?"
        );
        $stmt->execute([$ip, $since]);
        $count = (int) $stmt->fetchColumn() + 1;

        if ($count >= 3) {
            self::blockIp($ip, "Auto-blokir scanner/penyerang ({$count}x probe: {$uriPath})", 60);
        }

        self::logAndAlert(
            'suspicious_probe',
            $count >= 3 ? 'critical' : 'high',
            $uriPath,
            "{$matched} dari IP {$ip} (percobaan ke-{$count})." . ($count >= 3 ? ' IP diblokir otomatis 60 menit.' : ''),
            null,
            $count === 1 || $count === 3
        );

        return true;
    }

    public static function validateStrongPassword(string $password): array
    {
        if (strlen($password) < 12) {
            return ['ok' => false, 'message' => 'Password Admin wajib minimal 12 karakter agar tidak mudah dibobol.'];
        }
        if (! preg_match('/[A-Z]/', $password) || ! preg_match('/[a-z]/', $password)) {
            return ['ok' => false, 'message' => 'Password wajib mengandung kombinasi huruf BESAR dan huruf kecil.'];
        }
        if (! preg_match('/[0-9]/', $password)) {
            return ['ok' => false, 'message' => 'Password wajib mengandung minimal 1 angka.'];
        }
        if (! preg_match('/[^A-Za-z0-9]/', $password)) {
            return ['ok' => false, 'message' => 'Password wajib mengandung minimal 1 simbol (misal ! @ # $ % & *).'];
        }
        $weak = ['ambonai2026!', 'admin123456!', 'password123!', 'qwerty123456!'];
        if (in_array(strtolower($password), $weak, true)) {
            return ['ok' => false, 'message' => 'Password terlalu umum atau masih menggunakan password bawaan.'];
        }

        return ['ok' => true, 'message' => 'OK'];
    }

    public static function hashPassword(string $password): string
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return password_hash($password, PASSWORD_ARGON2ID);
        }

        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    public static function isUsingDefaultAdminPassword(array $adminUser): bool
    {
        $stmt = Database::pdo()->prepare('SELECT password_hash FROM users WHERE id = ?');
        $stmt->execute([(int) $adminUser['id']]);
        $hash = (string) ($stmt->fetchColumn() ?: '');

        return $hash !== '' && password_verify('AmbonAI2026!', $hash);
    }

    public static function logAndAlert(
        string $eventType,
        string $severity,
        string $targetIdentity,
        string $details,
        ?int $userId = null,
        bool $sendExternalAlert = false
    ): void {
        $ip = self::clientIp();
        $ua = self::userAgent();
        $uri = substr((string) ($_SERVER['REQUEST_URI'] ?? '/'), 0, 240);
        $now = gmdate('Y-m-d H:i:s');

        $notified = 0;
        if ($sendExternalAlert) {
            $notified = self::dispatchExternalAlert($eventType, $severity, $targetIdentity, $details, $ip, $ua, $now) ? 1 : 0;
        }

        try {
            Database::pdo()->prepare(
                'INSERT INTO security_events (event_type, severity, user_id, target_identity, ip_address, user_agent, request_uri, details, is_read, notified_external, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?)'
            )->execute([$eventType, $severity, $userId, $targetIdentity, $ip, $ua, $uri, $details, $notified, $now]);
        } catch (\Throwable $e) {
            // Never crash web request due to logging error
        }
    }

    public static function dispatchExternalAlert(
        string $eventType,
        string $severity,
        string $targetIdentity,
        string $details,
        string $ip,
        string $ua,
        string $timeUtc
    ): bool {
        $brand = Helpers::setting('brand_name', 'Ambon Creative');
        $baseUrl = Helpers::appBaseUrl();
        $witTime = gmdate('d M Y H:i:s', strtotime($timeUtc . ' UTC') + 9 * 3600) . ' WIT';
        $sevUpper = strtoupper($severity);

        $messageText = "🚨 PERINGATAN KEAMANAN [{$sevUpper}] — {$brand}\n"
            . "Kejadian: {$eventType}\n"
            . "Target: {$targetIdentity}\n"
            . "IP Pengakses: {$ip}\n"
            . "Waktu: {$witTime}\n"
            . "Detail: {$details}\n"
            . "Perangkat: {$ua}\n"
            . "Panel Keamanan: {$baseUrl}/admin#keamanan";

        $sentAny = false;

        // 1. Telegram Bot Real-Time Push Notification
        $tgToken = trim(Helpers::setting('security_telegram_bot_token', ''));
        $tgChat = trim(Helpers::setting('security_telegram_chat_id', ''));
        if ($tgToken !== '' && $tgChat !== '') {
            $res = Helpers::httpRequest(
                'POST',
                "https://api.telegram.org/bot{$tgToken}/sendMessage",
                [],
                [
                    'chat_id' => $tgChat,
                    'text' => $messageText,
                    'disable_web_page_preview' => true,
                ],
                6
            );
            if ($res['ok'] ?? false) {
                $sentAny = true;
            }
        }

        // 2. Webhook Notification (WhatsApp Gateway / Discord / Slack / n8n)
        $webhookUrl = trim(Helpers::setting('security_webhook_url', ''));
        if ($webhookUrl !== '' && preg_match('#^https?://#i', $webhookUrl)) {
            $res = Helpers::httpRequest(
                'POST',
                $webhookUrl,
                [],
                [
                    'content' => $messageText, // Discord compatible
                    'text' => $messageText,    // Slack compatible
                    'message' => $messageText, // Generic / WA gateway compatible
                    'event' => $eventType,
                    'severity' => $severity,
                    'ip' => $ip,
                    'target' => $targetIdentity,
                    'time_wit' => $witTime,
                ],
                6
            );
            if ($res['ok'] ?? false) {
                $sentAny = true;
            }
        }

        // 3. Email Notification (native PHP mail() on cPanel / Linux server)
        $alertEmail = trim(Helpers::setting('security_alert_email', ''));
        if ($alertEmail !== '' && filter_var($alertEmail, FILTER_VALIDATE_EMAIL) && function_exists('mail')) {
            $host = parse_url($baseUrl, PHP_URL_HOST) ?: 'ambon.creative.detikambon.com';
            $subject = "[{$sevUpper} KEAMANAN] {$brand}: {$eventType} dari IP {$ip}";
            $headers = "From: Keamanan {$brand} <security@{$host}>\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "X-Priority: 1 (Highest)\r\n";
            if (@mail($alertEmail, $subject, $messageText, $headers)) {
                $sentAny = true;
            }
        }

        return $sentAny;
    }

    public static function unreadAlertCount(): int
    {
        try {
            return (int) Database::pdo()->query(
                "SELECT COUNT(*) FROM security_events WHERE is_read = 0 AND severity IN ('critical', 'high', 'medium')"
            )->fetchColumn();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public static function recentEvents(int $limit = 35): array
    {
        $limit = max(5, min(100, $limit));
        return Database::pdo()->query(
            "SELECT * FROM security_events ORDER BY id DESC LIMIT {$limit}"
        )->fetchAll();
    }

    public static function blockedIps(): array
    {
        return Database::pdo()->query('SELECT * FROM blocked_ips ORDER BY id DESC LIMIT 50')->fetchAll();
    }

    public static function markAllRead(): void
    {
        Database::pdo()->exec('UPDATE security_events SET is_read = 1 WHERE is_read = 0');
    }
}
