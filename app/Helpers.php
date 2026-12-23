<?php

declare(strict_types=1);

namespace AmbonAI;

use PDO;

class Helpers
{
    private static array $envCache = [];
    private static bool $envLoaded = false;

    public static function loadEnv(string $envFile): void
    {
        if (self::$envLoaded) {
            return;
        }
        self::$envLoaded = true;
        if (! is_file($envFile)) {
            return;
        }
        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $line, 2);
            $k = trim($k);
            $v = trim($v);
            if ((str_starts_with($v, '"') && str_ends_with($v, '"')) || (str_starts_with($v, "'") && str_ends_with($v, "'"))) {
                $v = substr($v, 1, -1);
            }
            self::$envCache[$k] = $v;
            if (getenv($k) === false) {
                putenv("{$k}={$v}");
            }
        }
    }

    public static function env(string $key, mixed $default = null): mixed
    {
        $val = getenv($key);
        if ($val !== false) {
            return $val;
        }

        return self::$envCache[$key] ?? $default;
    }

    public static function setting(string $key, string $default = ''): string
    {
        $stmt = Database::pdo()->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
        $stmt->execute([$key]);
        $row = $stmt->fetch();

        return ($row && $row['setting_value'] !== null && $row['setting_value'] !== '')
            ? (string) $row['setting_value']
            : $default;
    }

    public static function allSettings(): array
    {
        $rows = Database::pdo()->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
        $out = [];
        foreach ($rows as $r) {
            $out[$r['setting_key']] = (string) ($r['setting_value'] ?? '');
        }

        return $out;
    }

    public static function setSetting(string $key, string $value): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $pdo = Database::pdo();
        $check = $pdo->prepare('SELECT setting_key FROM settings WHERE setting_key = ?');
        $check->execute([$key]);
        if ($check->fetch()) {
            $pdo->prepare('UPDATE settings SET setting_value = ?, updated_at = ? WHERE setting_key = ?')
                ->execute([$value, $now, $key]);
        } else {
            $pdo->prepare('INSERT INTO settings (setting_key, setting_value, updated_at) VALUES (?, ?, ?)')
                ->execute([$key, $value, $now]);
        }
    }

    public static function establishSession(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['ambonai_user_id'] = (int) $user['id'];
        $_SESSION['ambonai_session_ver'] = (int) ($user['session_version'] ?? 1);
        $_SESSION['ambonai_login_ua'] = hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $_SESSION['ambonai_last_active'] = time();
        $_SESSION['ambonai_csrf'] = bin2hex(random_bytes(24));
    }

    public static function currentUser(): ?array
    {
        if (empty($_SESSION['ambonai_user_id'])) {
            return null;
        }
        $stmt = Database::pdo()->prepare(
            'SELECT id, name, email, role, credits_idr, google_id, avatar_url, session_version, last_login_ip, last_login_at, created_at
             FROM users WHERE id = ?'
        );
        $stmt->execute([(int) $_SESSION['ambonai_user_id']]);
        $user = $stmt->fetch();
        if (! $user) {
            unset($_SESSION['ambonai_user_id']);
            return null;
        }

        // Invalidate session immediately if password was rotated or "logout all devices" was triggered
        $dbVer = (int) ($user['session_version'] ?? 1);
        $sessVer = (int) ($_SESSION['ambonai_session_ver'] ?? 0);
        if ($sessVer > 0 && $sessVer !== $dbVer) {
            $_SESSION = [];
            return null;
        }
        if ($sessVer === 0) {
            $_SESSION['ambonai_session_ver'] = $dbVer;
        }

        // Enforce 60-minute idle timeout on Admin accounts
        $now = time();
        $lastActive = (int) ($_SESSION['ambonai_last_active'] ?? $now);
        if (($user['role'] ?? '') === 'admin' && ($now - $lastActive) > 3600) {
            $_SESSION = [];
            return null;
        }

        // Detect stolen admin session cookie replayed on a different browser/User-Agent
        $curUaHash = hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $bindUaHash = (string) ($_SESSION['ambonai_login_ua'] ?? '');
        if (($user['role'] ?? '') === 'admin' && $bindUaHash !== '' && ! hash_equals($bindUaHash, $curUaHash)) {
            Services\SecurityService::logAndAlert(
                'session_hijack_suspect',
                'critical',
                (string) $user['email'],
                'Terdeteksi percobaan pembajakan sesi ADMIN (User-Agent berubah mendadak). Sesi diputus otomatis!',
                (int) $user['id'],
                true
            );
            $_SESSION = [];
            return null;
        }

        $_SESSION['ambonai_last_active'] = $now;

        return $user;
    }

    public static function csrfToken(): string
    {
        if (empty($_SESSION['ambonai_csrf'])) {
            $_SESSION['ambonai_csrf'] = bin2hex(random_bytes(24));
        }

        return (string) $_SESSION['ambonai_csrf'];
    }

    public static function verifyCsrf(): bool
    {
        $sent = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['_token'] ?? '');
        $expected = (string) ($_SESSION['ambonai_csrf'] ?? '');

        return $sent !== '' && $expected !== '' && hash_equals($expected, $sent);
    }

    public static function json(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    public static function jsonInput(): array
    {
        $raw = (string) file_get_contents('php://input');
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    public static function formatRp(int|float $amount): string
    {
        return 'Rp ' . number_format((float) $amount, 0, ',', '.');
    }

    public static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function appBaseUrl(): string
    {
        $configured = trim((string) self::env('APP_URL', ''));
        if ($configured !== '') {
            return rtrim($configured, '/');
        }
        $https = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $scheme = $https ? 'https' : 'http';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '127.0.0.1:8090');

        return $scheme . '://' . $host;
    }

    public static function httpRequest(string $method, string $url, array $headers = [], mixed $body = null, int $timeout = 30, bool $isMultipart = false): array
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 12);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));

        $hdrList = [];
        foreach ($headers as $k => $v) {
            $hdrList[] = "{$k}: {$v}";
        }

        if ($body !== null) {
            if ($isMultipart) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            } else {
                $payload = is_string($body) ? $body : json_encode($body, JSON_UNESCAPED_UNICODE);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
                $hasCt = false;
                foreach ($headers as $k => $v) {
                    if (strtolower($k) === 'content-type') {
                        $hasCt = true;
                    }
                }
                if (! $hasCt) {
                    $hdrList[] = 'Content-Type: application/json';
                }
            }
        }

        if (! empty($hdrList)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $hdrList);
        }

        $respBody = curl_exec($ch);
        $err = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);

        if ($respBody === false) {
            return ['ok' => false, 'status' => 0, 'body' => '', 'json' => null, 'content_type' => '', 'error' => $err ?: 'cURL error'];
        }

        $json = json_decode((string) $respBody, true);

        return [
            'ok' => $status >= 200 && $status < 300,
            'status' => $status,
            'body' => (string) $respBody,
            'json' => is_array($json) ? $json : null,
            'content_type' => $contentType,
            'error' => null,
        ];
    }

    public static function randomHex(int $bytes = 8): string
    {
        return bin2hex(random_bytes($bytes));
    }
}
