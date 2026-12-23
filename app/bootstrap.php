<?php

declare(strict_types=1);

define('AMBONAI_ROOT', dirname(__DIR__));

function base_path(string $path = ''): string
{
    return $path === '' ? AMBONAI_ROOT : AMBONAI_ROOT . DIRECTORY_SEPARATOR . ltrim($path, '/\\');
}

function public_path(string $path = ''): string
{
    return base_path('public' . ($path === '' ? '' : DIRECTORY_SEPARATOR . ltrim($path, '/\\')));
}

function env(string $key, mixed $default = null): mixed
{
    return \AmbonAI\Helpers::env($key, $default);
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'AmbonAI\\';
    if (! str_starts_with($class, $prefix)) {
        return;
    }
    $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix)));
    $file = base_path('app/' . $rel . '.php');
    if (is_file($file)) {
        require_once $file;
    }
});

\AmbonAI\Helpers::loadEnv(base_path('.env'));

if (PHP_SAPI !== 'cli') {
    \AmbonAI\Services\SecurityService::sendSecurityHeaders();
}

if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.use_only_cookies', '1');
    $isHttps = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $isHttps,
    ]);
    session_start();
}

// Ensure SQLite/MySQL tables & defaults exist
\AmbonAI\Database::pdo();
