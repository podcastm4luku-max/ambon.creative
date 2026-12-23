<?php

declare(strict_types=1);

namespace AmbonAI;

use PDO;
use RuntimeException;

class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $driver = strtolower((string) env('DB_CONNECTION', 'sqlite'));

        if ($driver === 'mysql') {
            $host = (string) env('DB_HOST', '127.0.0.1');
            $port = (string) env('DB_PORT', '3306');
            $db   = (string) env('DB_DATABASE', 'ambonai_creative');
            $user = (string) env('DB_USERNAME', 'root');
            $pass = (string) env('DB_PASSWORD', '');

            $dsn = "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4";
            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } else {
            $path = (string) env('DB_DATABASE', base_path('storage/database.sqlite'));
            $dir = dirname($path);
            if (! is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            $pdo = new PDO('sqlite:' . $path, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pdo->exec('PRAGMA journal_mode = WAL;');
            $pdo->exec('PRAGMA foreign_keys = ON;');
        }

        self::$pdo = $pdo;
        self::migrate($pdo, $driver);

        return self::$pdo;
    }

    private static function migrate(PDO $pdo, string $driver): void
    {
        $autoInc = $driver === 'mysql'
            ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY'
            : 'INTEGER PRIMARY KEY AUTOINCREMENT';

        $pdo->exec("CREATE TABLE IF NOT EXISTS users (
            id {$autoInc},
            name VARCHAR(120) NOT NULL,
            email VARCHAR(160) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            role VARCHAR(20) NOT NULL DEFAULT 'user',
            credits_idr INTEGER NOT NULL DEFAULT 0,
            google_id VARCHAR(120) NULL,
            avatar_url TEXT NULL,
            created_at VARCHAR(32) NOT NULL
        )");

        self::ensureUserColumns($pdo, $driver);

        $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
            setting_key VARCHAR(120) PRIMARY KEY,
            setting_value TEXT NULL,
            updated_at VARCHAR(32) NOT NULL
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS packages (
            id {$autoInc},
            slug VARCHAR(60) NOT NULL UNIQUE,
            name VARCHAR(120) NOT NULL,
            tagline VARCHAR(180) NOT NULL DEFAULT '',
            price_idr INTEGER NOT NULL,
            credits_idr INTEGER NOT NULL,
            badge VARCHAR(40) NOT NULL DEFAULT '',
            is_featured INTEGER NOT NULL DEFAULT 0,
            sort_order INTEGER NOT NULL DEFAULT 1,
            is_active INTEGER NOT NULL DEFAULT 1
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS transactions (
            id {$autoInc},
            order_code VARCHAR(60) NOT NULL UNIQUE,
            user_id INTEGER NOT NULL,
            package_id INTEGER NULL,
            package_name VARCHAR(120) NOT NULL,
            amount_idr INTEGER NOT NULL,
            credits_idr INTEGER NOT NULL,
            payment_method VARCHAR(40) NOT NULL DEFAULT 'qris',
            gateway VARCHAR(40) NOT NULL DEFAULT 'manual',
            status VARCHAR(30) NOT NULL DEFAULT 'pending',
            checkout_url TEXT NULL,
            payment_proof TEXT NULL,
            external_ref VARCHAR(120) NULL,
            notes TEXT NULL,
            created_at VARCHAR(32) NOT NULL,
            paid_at VARCHAR(32) NULL
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS generations (
            id {$autoInc},
            user_id INTEGER NOT NULL,
            category VARCHAR(30) NOT NULL DEFAULT 'video',
            tool_id VARCHAR(60) NOT NULL DEFAULT 'text_to_video',
            provider VARCHAR(30) NOT NULL DEFAULT 'aiport',
            model_id VARCHAR(160) NOT NULL DEFAULT '',
            model_label VARCHAR(160) NOT NULL DEFAULT '',
            prompt TEXT NOT NULL,
            settings_json TEXT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'queued',
            remote_status_url TEXT NULL,
            remote_response_url TEXT NULL,
            result_url TEXT NULL,
            local_file_url TEXT NULL,
            tts_audio_url TEXT NULL,
            cost_idr INTEGER NOT NULL DEFAULT 0,
            refunded INTEGER NOT NULL DEFAULT 0,
            error_message TEXT NULL,
            created_at VARCHAR(32) NOT NULL,
            updated_at VARCHAR(32) NOT NULL
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS security_events (
            id {$autoInc},
            event_type VARCHAR(60) NOT NULL,
            severity VARCHAR(20) NOT NULL DEFAULT 'medium',
            user_id INTEGER NULL,
            target_identity VARCHAR(180) NOT NULL DEFAULT '',
            ip_address VARCHAR(64) NOT NULL DEFAULT '',
            user_agent VARCHAR(255) NOT NULL DEFAULT '',
            request_uri VARCHAR(255) NOT NULL DEFAULT '',
            details TEXT NOT NULL,
            is_read INTEGER NOT NULL DEFAULT 0,
            notified_external INTEGER NOT NULL DEFAULT 0,
            created_at VARCHAR(32) NOT NULL
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS blocked_ips (
            id {$autoInc},
            ip_address VARCHAR(64) NOT NULL UNIQUE,
            reason VARCHAR(255) NOT NULL DEFAULT '',
            expires_at VARCHAR(32) NULL,
            created_at VARCHAR(32) NOT NULL
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS voice_clones (
            id {$autoInc},
            user_id INTEGER NOT NULL,
            name VARCHAR(120) NOT NULL,
            gender VARCHAR(20) NOT NULL DEFAULT 'female',
            sample_url TEXT NOT NULL,
            elevenlabs_voice_id VARCHAR(120) NULL,
            created_at VARCHAR(32) NOT NULL
        )");

        self::ensureVoiceCloneColumns($pdo, $driver);

        self::seedDefaults($pdo);
    }

    private static function ensureUserColumns(PDO $pdo, string $driver): void
    {
        $existing = [];
        if ($driver === 'mysql') {
            foreach ($pdo->query('SHOW COLUMNS FROM users')->fetchAll() as $col) {
                if (isset($col['Field'])) {
                    $existing[strtolower((string) $col['Field'])] = true;
                }
            }
        } else {
            foreach ($pdo->query('PRAGMA table_info(users)')->fetchAll() as $col) {
                if (isset($col['name'])) {
                    $existing[strtolower((string) $col['name'])] = true;
                }
            }
        }

        $required = [
            'google_id' => 'VARCHAR(120) NULL',
            'avatar_url' => 'TEXT NULL',
            'session_version' => 'INTEGER NOT NULL DEFAULT 1',
            'last_login_ip' => 'VARCHAR(64) NULL',
            'last_login_at' => 'VARCHAR(32) NULL',
        ];

        foreach ($required as $name => $definition) {
            if (! isset($existing[$name])) {
                $pdo->exec("ALTER TABLE users ADD COLUMN {$name} {$definition}");
            }
        }
    }

    private static function ensureVoiceCloneColumns(PDO $pdo, string $driver): void
    {
        $existing = [];
        if ($driver === 'mysql') {
            foreach ($pdo->query('SHOW COLUMNS FROM voice_clones')->fetchAll() as $col) {
                if (isset($col['Field'])) {
                    $existing[strtolower((string) $col['Field'])] = true;
                }
            }
        } else {
            foreach ($pdo->query('PRAGMA table_info(voice_clones)')->fetchAll() as $col) {
                if (isset($col['name'])) {
                    $existing[strtolower((string) $col['name'])] = true;
                }
            }
        }

        if (! isset($existing['elevenlabs_voice_id'])) {
            $pdo->exec('ALTER TABLE voice_clones ADD COLUMN elevenlabs_voice_id VARCHAR(120) NULL');
        }
    }

    private static function seedDefaults(PDO $pdo): void
    {
        $now = gmdate('Y-m-d H:i:s');

        $defaults = [
            'brand_name' => 'Ambon Creative',
            'brand_tagline' => 'Buat video sinematik, presenter berita AI, gambar 4K, dan suara Bahasa Indonesia dalam satu studio kreatif.',
            'welcome_bonus_idr' => '5000',
            'profit_margin_pct' => '35',
            'usd_to_idr' => '16500',
            'fal_api_key' => (string) env('FAL_API_KEY', ''),
            'aiport_api_key' => (string) env('AIPORT_API_KEY', ''),
            'aiport_base_url' => (string) env('AIPORT_BASE_URL', 'https://aiport.id'),
            'replicate_api_key' => (string) env('REPLICATE_API_KEY', ''),
            'elevenlabs_api_key' => (string) env('ELEVENLABS_API_KEY', ''),
            'elevenlabs_model_id' => (string) env('ELEVENLABS_MODEL_ID', 'eleven_multilingual_v2'),
            'elevenlabs_default_voice_id' => (string) env('ELEVENLABS_DEFAULT_VOICE_ID', ''),
            'ffmpeg_path' => (string) env('FFMPEG_PATH', 'ffmpeg'),
            'local_api_key' => '',
            'local_render_cost_idr' => '0',
            'self_hosted_api_url' => (string) env('SELF_HOSTED_API_URL', 'http://127.0.0.1:8100'),
            'self_hosted_api_key' => (string) env('SELF_HOSTED_API_KEY', 'amboina-ai-secret-2026'),
            'self_hosted_cost_idr' => '0',
            'payment_gateway' => 'manual', // manual | tripay | midtrans
            'tripay_mode' => 'sandbox',
            'tripay_api_key' => '',
            'tripay_private_key' => '',
            'tripay_merchant_code' => '',
            'midtrans_mode' => 'sandbox',
            'midtrans_server_key' => '',
            'midtrans_client_key' => '',
            'manual_bank_name' => 'BCA',
            'manual_bank_account' => 'Silakan isi No. Rekening di Panel Admin',
            'manual_bank_holder' => 'AmbonAI Creative',
            'manual_ovo_number' => '08xx-xxxx-xxxx',
            'manual_qris_image' => '',
            'support_whatsapp' => '6281234567890',
            'google_client_id' => (string) env('GOOGLE_CLIENT_ID', ''),
            'google_client_secret' => (string) env('GOOGLE_CLIENT_SECRET', ''),
            'google_redirect_uri' => (string) env('GOOGLE_REDIRECT_URI', ''),
            'admin_google_email' => (string) env('ADMIN_GOOGLE_EMAIL', ''),
            'security_alert_email' => (string) env('SECURITY_ALERT_EMAIL', 'podcast.m4luku@gmail.com'),
            'security_telegram_bot_token' => (string) env('SECURITY_TELEGRAM_BOT_TOKEN', ''),
            'security_telegram_chat_id' => (string) env('SECURITY_TELEGRAM_CHAT_ID', ''),
            'security_webhook_url' => (string) env('SECURITY_WEBHOOK_URL', ''),
            'security_max_attempts' => '5',
            'security_lockout_minutes' => '15',
            'security_alert_on_new_ip' => '1',
        ];

        $checkStmt = $pdo->prepare('SELECT setting_key FROM settings WHERE setting_key = ?');
        $insStmt = $pdo->prepare('INSERT INTO settings (setting_key, setting_value, updated_at) VALUES (?, ?, ?)');
        foreach ($defaults as $k => $v) {
            $checkStmt->execute([$k]);
            if (! $checkStmt->fetch()) {
                $insStmt->execute([$k, $v, $now]);
            }
        }

        // Seed default credit packages
        $pkgCount = (int) $pdo->query('SELECT COUNT(*) FROM packages')->fetchColumn();
        if ($pkgCount === 0) {
            $packages = [
                ['starter', 'Starter Kreator', 'Cocok untuk uji coba gambar 4K & video pendek', 25000, 25000, 'Hemat', 0, 1],
                ['pro-kreator', 'Kreator Pro', 'Paling laris untuk konten berita, Reels & YouTube', 50000, 55000, 'Terlaris (+10%)', 1, 2],
                ['studio-media', 'Studio Media', 'Ideal untuk tim redaksi, iklan & presenter AI 30-60d', 150000, 175000, 'Bonus 25rb', 0, 3],
                ['broadcast-enterprise', 'Broadcast TV 24 Jam', 'Kapasitas tinggi untuk produksi harian stasiun TV', 500000, 620000, 'Bonus 120rb', 0, 4],
            ];
            $pStmt = $pdo->prepare('INSERT INTO packages (slug, name, tagline, price_idr, credits_idr, badge, is_featured, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)');
            foreach ($packages as $p) {
                $pStmt->execute($p);
            }
        }

        // Seed default admin account if no users exist yet
        $userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        if ($userCount === 0) {
            $adminEmail = (string) env('ADMIN_EMAIL', 'admin@ambonai.id');
            $adminPass  = (string) env('ADMIN_PASSWORD', 'AmbonAI2026!');
            $uStmt = $pdo->prepare('INSERT INTO users (name, email, password_hash, role, credits_idr, created_at) VALUES (?, ?, ?, ?, ?, ?)');
            $uStmt->execute([
                'Administrator AmbonAI',
                $adminEmail,
                password_hash($adminPass, PASSWORD_BCRYPT),
                'admin',
                250000,
                $now,
            ]);
        }
    }
}
