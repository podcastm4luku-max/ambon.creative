<?php

declare(strict_types=1);

namespace AmbonAI\Services;

use AmbonAI\Database;
use AmbonAI\Helpers;

class GoogleAuthService
{
    public static function clientId(): string
    {
        return trim(Helpers::setting('google_client_id', (string) env('GOOGLE_CLIENT_ID', '')));
    }

    public static function clientSecret(): string
    {
        return trim(Helpers::setting('google_client_secret', (string) env('GOOGLE_CLIENT_SECRET', '')));
    }

    public static function redirectUri(): string
    {
        $custom = trim(Helpers::setting('google_redirect_uri', (string) env('GOOGLE_REDIRECT_URI', '')));
        if ($custom !== '') {
            return $custom;
        }

        return Helpers::appBaseUrl() . '/auth/google/callback';
    }

    public static function isConfigured(): bool
    {
        return self::clientId() !== '' && self::clientSecret() !== '';
    }

    public static function buildAuthUrl(string $origin = 'login'): string
    {
        $state = Helpers::randomHex(20);
        $_SESSION['ambonai_google_state'] = $state;
        $_SESSION['ambonai_google_origin'] = in_array($origin, ['register', 'admin'], true) ? $origin : 'login';

        $params = [
            'client_id' => self::clientId(),
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'access_type' => 'online',
            'prompt' => 'select_account',
            'state' => $state,
        ];

        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @return array{ok: bool, user_id?: int, is_new?: bool, error?: string}
     */
    public static function handleCallback(string $code, string $state): array
    {
        $expectedState = (string) ($_SESSION['ambonai_google_state'] ?? '');
        unset($_SESSION['ambonai_google_state']);

        if ($state === '' || $expectedState === '' || ! hash_equals($expectedState, $state)) {
            return ['ok' => false, 'error' => 'Sesi login Google kedaluwarsa atau tidak valid. Silakan coba lagi.'];
        }

        if ($code === '') {
            return ['ok' => false, 'error' => 'Kode otorisasi Google tidak diterima.'];
        }

        if (! self::isConfigured()) {
            return ['ok' => false, 'error' => 'Google OAuth belum dikonfigurasi di Panel Admin.'];
        }

        $tokenBody = http_build_query([
            'code' => $code,
            'client_id' => self::clientId(),
            'client_secret' => self::clientSecret(),
            'redirect_uri' => self::redirectUri(),
            'grant_type' => 'authorization_code',
        ]);

        $tokenResp = Helpers::httpRequest(
            'POST',
            'https://oauth2.googleapis.com/token',
            ['Content-Type' => 'application/x-www-form-urlencoded'],
            $tokenBody,
            25
        );

        if (! $tokenResp['ok'] || ! is_array($tokenResp['json']) || empty($tokenResp['json']['access_token'])) {
            $detail = (string) ($tokenResp['json']['error_description'] ?? $tokenResp['json']['error'] ?? $tokenResp['error'] ?? 'HTTP ' . $tokenResp['status']);
            return ['ok' => false, 'error' => 'Gagal menukar token Google (' . $detail . '). Pastikan Client ID, Client Secret, dan Redirect URI sudah sesuai.'];
        }

        $accessToken = (string) $tokenResp['json']['access_token'];

        $profileResp = Helpers::httpRequest(
            'GET',
            'https://openidconnect.googleapis.com/v1/userinfo',
            ['Authorization' => 'Bearer ' . $accessToken],
            null,
            20
        );

        if (! $profileResp['ok'] || ! is_array($profileResp['json'])) {
            return ['ok' => false, 'error' => 'Gagal mengambil profil akun Google Anda. Silakan coba lagi.'];
        }

        $profile = $profileResp['json'];
        $googleId = trim((string) ($profile['sub'] ?? ''));
        $email = strtolower(trim((string) ($profile['email'] ?? '')));
        $name = trim((string) ($profile['name'] ?? ''));
        $avatar = trim((string) ($profile['picture'] ?? ''));

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Akun Google tidak menyertakan alamat email yang valid.'];
        }

        if ($name === '') {
            $name = strstr($email, '@', true) ?: 'Kreator Amboina';
        }

        $pdo = Database::pdo();
        $found = null;

        if ($googleId !== '') {
            $stmt = $pdo->prepare('SELECT * FROM users WHERE google_id = ? LIMIT 1');
            $stmt->execute([$googleId]);
            $found = $stmt->fetch() ?: null;
        }

        if (! $found) {
            $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            $found = $stmt->fetch() ?: null;
        }

        $isNew = false;
        $adminGoogleEmail = strtolower(trim(Helpers::setting('admin_google_email', (string) env('ADMIN_GOOGLE_EMAIL', ''))));
        $isConfiguredAdmin = $adminGoogleEmail !== '' && $email === $adminGoogleEmail;
        $role = 'user';

        if ($found) {
            $userId = (int) $found['id'];
            $role = $isConfiguredAdmin ? 'admin' : (string) ($found['role'] ?? 'user');
            $pdo->prepare('UPDATE users SET google_id = ?, avatar_url = ?, role = ? WHERE id = ?')
                ->execute([
                    $googleId !== '' ? $googleId : ($found['google_id'] ?? null),
                    $avatar !== '' ? $avatar : ($found['avatar_url'] ?? null),
                    $role,
                    $userId,
                ]);
        } else {
            $isNew = true;
            $role = $isConfiguredAdmin ? 'admin' : 'user';
            $bonus = max(0, (int) Helpers::setting('welcome_bonus_idr', '5000'));
            $randomPass = password_hash(Helpers::randomHex(24), PASSWORD_BCRYPT);
            $pdo->prepare('INSERT INTO users (name, email, password_hash, role, credits_idr, google_id, avatar_url, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([
                    $name,
                    $email,
                    $randomPass,
                    $role,
                    $bonus,
                    $googleId !== '' ? $googleId : null,
                    $avatar !== '' ? $avatar : null,
                    gmdate('Y-m-d H:i:s'),
                ]);
            $userId = (int) $pdo->lastInsertId();
        }

        $origin = (string) ($_SESSION['ambonai_google_origin'] ?? 'login');
        unset($_SESSION['ambonai_google_origin']);

        $uRowStmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $uRowStmt->execute([$userId]);
        $uRow = $uRowStmt->fetch() ?: ['id' => $userId, 'email' => $email, 'role' => $role, 'session_version' => 1];

        Helpers::establishSession($uRow);
        SecurityService::recordSuccessfulLogin($uRow, 'google');

        return ['ok' => true, 'user_id' => $userId, 'is_new' => $isNew, 'role' => $role, 'origin' => $origin];
    }
}
