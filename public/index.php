<?php

declare(strict_types=1);

// Allow PHP built-in dev server to serve static files directly
if (PHP_SAPI === 'cli-server') {
    $staticFile = __DIR__ . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (is_file($staticFile)) {
        return false;
    }
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

use AmbonAI\Database;
use AmbonAI\Helpers;
use AmbonAI\Services\FfmpegService;
use AmbonAI\Services\GoogleAuthService;
use AmbonAI\Services\LocalStudioApiService;
use AmbonAI\Services\ModelCatalog;
use AmbonAI\Services\MultiProviderAiService;
use AmbonAI\Services\PaymentService;
use AmbonAI\Services\SelfHostedAiService;
use AmbonAI\Services\VoiceTtsService;

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$uriPath = rtrim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/') ?: '/';
$user = Helpers::currentUser();
$settings = Helpers::allSettings();

function renderPage(string $viewName, string $title, string $activeNav, array $vars = []): never
{
    $user = Helpers::currentUser();
    $settings = Helpers::allSettings();
    extract($vars, EXTR_SKIP);
    ob_start();
    require base_path('views/' . $viewName . '.php');
    $contentHtml = (string) ob_get_clean();
    $pageTitle = $title;
    require base_path('views/layout.php');
    exit;
}

function redirectTo(string $path): never
{
    header('Location: ' . $path);
    exit;
}

// =========================================================================
// WEBHOOKS (Payment Gateway Callbacks — no CSRF)
// =========================================================================
if ($method === 'POST' && $uriPath === '/api/webhook/tripay') {
    $raw = (string) file_get_contents('php://input');
    $sig = (string) ($_SERVER['HTTP_X_CALLBACK_SIGNATURE'] ?? '');
    $r = PaymentService::handleTripayWebhook($raw, $sig);
    Helpers::json(['success' => $r['ok'], 'message' => $r['message']], $r['status']);
}

if ($method === 'POST' && $uriPath === '/api/webhook/midtrans') {
    $r = PaymentService::handleMidtransWebhook(Helpers::jsonInput());
    Helpers::json(['ok' => $r['ok'], 'message' => $r['message']], $r['status']);
}

// =========================================================================
// STANDALONE LOCAL STUDIO REST API v1 (FFmpeg + TTS — Bearer API Key)
// =========================================================================
if ($method === 'GET' && $uriPath === '/api/v1/health') {
    Helpers::json([
        'ok' => true,
        'engine' => 'Amboina Local Studio API (FFmpeg + TTS)',
        'ffmpeg_available' => FfmpegService::isAvailable(),
        'ffmpeg_binary' => FfmpegService::binary(),
        'voices' => array_map(static fn (array $v): array => [
            'id' => $v['id'],
            'name' => $v['name'],
            'gender' => $v['gender'],
            'role' => $v['role'],
        ], VoiceTtsService::catalog()),
        'endpoints' => [
            'GET /api/v1/health',
            'POST /api/v1/render-video',
            'POST /api/v1/render-image',
            'POST /api/v1/tts',
        ],
    ]);
}

if ($method === 'POST' && $uriPath === '/api/v1/render-video') {
    if (! LocalStudioApiService::verifyRequestApiKey()) {
        Helpers::json(['ok' => false, 'message' => 'Unauthorized: Header Authorization: Bearer <LOCAL_API_KEY> atau X-API-Key tidak valid.'], 401);
    }
    $res = LocalStudioApiService::renderVideo(Helpers::jsonInput());
    if ($res['ok'] ?? false) {
        $base = Helpers::appBaseUrl();
        $res['video_url'] = $base . $res['local_file_url'];
        $res['audio_url'] = ! empty($res['tts_audio_url']) ? ($base . $res['tts_audio_url']) : null;
    }
    Helpers::json($res, ($res['ok'] ?? false) ? 200 : 422);
}

if ($method === 'POST' && $uriPath === '/api/v1/render-image') {
    if (! LocalStudioApiService::verifyRequestApiKey()) {
        Helpers::json(['ok' => false, 'message' => 'Unauthorized: Header Authorization: Bearer <LOCAL_API_KEY> atau X-API-Key tidak valid.'], 401);
    }
    $res = LocalStudioApiService::renderImage(Helpers::jsonInput());
    if ($res['ok'] ?? false) {
        $res['image_url'] = Helpers::appBaseUrl() . $res['local_file_url'];
    }
    Helpers::json($res, ($res['ok'] ?? false) ? 200 : 422);
}

if ($method === 'POST' && $uriPath === '/api/v1/tts') {
    if (! LocalStudioApiService::verifyRequestApiKey()) {
        Helpers::json(['ok' => false, 'message' => 'Unauthorized: Header Authorization: Bearer <LOCAL_API_KEY> atau X-API-Key tidak valid.'], 401);
    }
    $in = Helpers::jsonInput();
    $audioRel = VoiceTtsService::synthesizeToFile((string) ($in['text'] ?? $in['prompt'] ?? ''), (string) ($in['voice_id'] ?? 'nadya_news'));
    if (! $audioRel) {
        Helpers::json(['ok' => false, 'message' => 'Gagal membuat audio TTS.'], 422);
    }
    Helpers::json([
        'ok' => true,
        'audio_url' => Helpers::appBaseUrl() . $audioRel,
        'local_path' => $audioRel,
    ]);
}

// =========================================================================
// AUTH ROUTES (Google OAuth 2.0 Passwordless + Dedicated Admin Access)
// =========================================================================
if ($method === 'GET' && $uriPath === '/auth/google') {
    if ($user) {
        redirectTo('/studio');
    }
    $origin = (string) ($_GET['origin'] ?? 'login');
    if (! GoogleAuthService::isConfigured()) {
        $_SESSION['ambonai_auth_error'] = 'Login Google belum dikonfigurasi. Admin silakan isi Google Client ID & Client Secret di Panel Admin (/admin) atau file .env.';
        redirectTo($origin === 'register' ? '/register' : ($origin === 'admin' ? '/admin/login' : '/login'));
    }
    redirectTo(GoogleAuthService::buildAuthUrl($origin));
}

if ($method === 'GET' && $uriPath === '/auth/google/callback') {
    if (! empty($_GET['error'])) {
        $_SESSION['ambonai_auth_error'] = 'Login Google dibatalkan atau ditolak oleh pengguna.';
        redirectTo('/login');
    }
    $code = trim((string) ($_GET['code'] ?? ''));
    $state = trim((string) ($_GET['state'] ?? ''));
    $res = GoogleAuthService::handleCallback($code, $state);
    if (! ($res['ok'] ?? false)) {
        $_SESSION['ambonai_auth_error'] = (string) ($res['error'] ?? 'Gagal masuk dengan Google.');
        redirectTo('/login');
    }
    if (($res['origin'] ?? '') === 'admin' && ($res['role'] ?? '') === 'admin') {
        redirectTo('/admin');
    }
    redirectTo('/studio');
}

if ($uriPath === '/login') {
    if ($user) {
        redirectTo('/studio');
    }
    $error = (string) ($_SESSION['ambonai_auth_error'] ?? '');
    unset($_SESSION['ambonai_auth_error']);
    if ($method === 'POST') {
        if (! Helpers::verifyCsrf()) {
            $error = 'Sesi formulir tidak valid. Silakan muat ulang halaman.';
        } else {
            $identity = trim((string) ($_POST['email'] ?? ''));
            $pass = (string) ($_POST['password'] ?? '');
            if ($identity === '' || $pass === '') {
                $error = 'Isi email/nama dan password Anda.';
            } else {
                $stmt = Database::pdo()->prepare('SELECT * FROM users WHERE LOWER(email) = LOWER(?) OR LOWER(name) = LOWER(?)');
                $stmt->execute([$identity, $identity]);
                $found = null;
                foreach ($stmt->fetchAll() as $candidate) {
                    if (password_verify($pass, (string) $candidate['password_hash'])) {
                        $found = $candidate;
                        break;
                    }
                }
                if ($found) {
                    session_regenerate_id(true);
                    $_SESSION['ambonai_user_id'] = (int) $found['id'];
                    redirectTo(($found['role'] ?? '') === 'admin' ? '/admin' : '/studio');
                }
                $error = 'Nama/email atau password salah.';
            }
        }
    }
    renderPage('auth', 'Masuk Akun', 'login', [
        'authMode' => 'login',
        'error' => $error,
        'googleConfigured' => GoogleAuthService::isConfigured(),
    ]);
}

if ($uriPath === '/register') {
    if ($user) {
        redirectTo('/studio');
    }
    $error = (string) ($_SESSION['ambonai_auth_error'] ?? '');
    unset($_SESSION['ambonai_auth_error']);
    if ($method === 'POST') {
        if (! Helpers::verifyCsrf()) {
            $error = 'Sesi formulir tidak valid.';
        } else {
            $name = trim((string) ($_POST['name'] ?? ''));
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $pass = (string) ($_POST['password'] ?? '');
            if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 6) {
                $error = 'Isi nama, email valid, dan password minimal 6 karakter.';
            } else {
                $pdo = Database::pdo();
                $exists = $pdo->prepare('SELECT id FROM users WHERE email = ?');
                $exists->execute([$email]);
                if ($exists->fetch()) {
                    $error = 'Email tersebut sudah terdaftar. Silakan masuk.';
                } else {
                    $bonus = max(0, (int) Helpers::setting('welcome_bonus_idr', '5000'));
                    $pdo->prepare('INSERT INTO users (name, email, password_hash, role, credits_idr, created_at) VALUES (?, ?, ?, ?, ?, ?)')
                        ->execute([$name, $email, password_hash($pass, PASSWORD_BCRYPT), 'user', $bonus, gmdate('Y-m-d H:i:s')]);
                    session_regenerate_id(true);
                    $_SESSION['ambonai_user_id'] = (int) $pdo->lastInsertId();
                    redirectTo('/studio');
                }
            }
        }
    }
    renderPage('auth', 'Daftar Gratis', 'register', [
        'authMode' => 'register',
        'error' => $error,
        'googleConfigured' => GoogleAuthService::isConfigured(),
    ]);
}

if ($uriPath === '/admin/login') {
    redirectTo($user && ($user['role'] ?? '') === 'admin' ? '/admin' : '/login');
}

if ($method === 'POST' && $uriPath === '/logout') {
    $_SESSION = [];
    session_destroy();
    redirectTo('/');
}

// =========================================================================
// PUBLIC LANDING PAGE
// =========================================================================
if ($method === 'GET' && $uriPath === '/') {
    $packages = Database::pdo()->query('SELECT * FROM packages WHERE is_active = 1 ORDER BY sort_order ASC')->fetchAll();
    renderPage('home', 'Beranda', 'home', [
        'videoEngines' => ModelCatalog::videoEngines(),
        'imageEngines' => ModelCatalog::imageEngines(),
        'tenTools' => ModelCatalog::tenTools(),
        'packages' => $packages,
    ]);
}

// =========================================================================
// AUTHENTICATED STUDIO PAGE
// =========================================================================
if ($method === 'GET' && $uriPath === '/studio') {
    if (! $user) {
        redirectTo('/login');
    }
    $stmt = Database::pdo()->prepare('SELECT * FROM generations WHERE user_id = ? ORDER BY id DESC LIMIT 30');
    $stmt->execute([(int) $user['id']]);
    $generations = $stmt->fetchAll();

    renderPage('studio', 'Studio AI', 'studio', [
        'videoEngines' => ModelCatalog::videoEngines(),
        'imageEngines' => ModelCatalog::imageEngines(),
        'tenTools' => ModelCatalog::tenTools(),
        'voices' => VoiceTtsService::catalog(),
        'generations' => $generations,
        'ffmpegReady' => FfmpegService::isAvailable(),
        'selfHostedHealth' => SelfHostedAiService::health(),
    ]);
}

// =========================================================================
// STUDIO JSON API ENDPOINTS
// =========================================================================
if ($method === 'POST' && $uriPath === '/api/ai/video') {
    if (! $user) {
        Helpers::json(['ok' => false, 'message' => 'Silakan masuk terlebih dahulu.'], 401);
    }
    if (! Helpers::verifyCsrf()) {
        Helpers::json(['ok' => false, 'message' => 'Token CSRF tidak valid.'], 419);
    }
    Helpers::json(MultiProviderAiService::submitVideo((int) $user['id'], Helpers::jsonInput()));
}

if ($method === 'POST' && $uriPath === '/api/ai/image') {
    if (! $user) {
        Helpers::json(['ok' => false, 'message' => 'Silakan masuk terlebih dahulu.'], 401);
    }
    if (! Helpers::verifyCsrf()) {
        Helpers::json(['ok' => false, 'message' => 'Token CSRF tidak valid.'], 419);
    }
    Helpers::json(MultiProviderAiService::submitImage((int) $user['id'], Helpers::jsonInput()));
}

if ($method === 'POST' && $uriPath === '/api/ai/voice') {
    if (! $user) {
        Helpers::json(['ok' => false, 'message' => 'Silakan masuk terlebih dahulu.'], 401);
    }
    if (! Helpers::verifyCsrf()) {
        Helpers::json(['ok' => false, 'message' => 'Token CSRF tidak valid.'], 419);
    }
    $in = Helpers::jsonInput();
    $audioUrl = VoiceTtsService::synthesizeToFile((string) ($in['text'] ?? ''), (string) ($in['voice_id'] ?? 'nadya_news'));
    if (! $audioUrl) {
        Helpers::json(['ok' => false, 'message' => 'Gagal membuat audio narasi.'], 500);
    }
    Helpers::json(['ok' => true, 'audio_url' => $audioUrl]);
}

if ($method === 'POST' && $uriPath === '/api/upload-media') {
    if (! $user) {
        Helpers::json(['ok' => false, 'message' => 'Unauthorized'], 401);
    }
    if (! Helpers::verifyCsrf()) {
        Helpers::json(['ok' => false, 'message' => 'CSRF invalid'], 419);
    }
    if (empty($_FILES['file']['tmp_name'])) {
        Helpers::json(['ok' => false, 'message' => 'File tidak ditemukan.'], 422);
    }
    $ext = strtolower(pathinfo((string) ($_FILES['file']['name'] ?? ''), PATHINFO_EXTENSION));
    if (! in_array($ext, ['mp3', 'wav', 'm4a', 'ogg', 'mp4', 'webm', 'jpg', 'jpeg', 'png', 'webp'], true)) {
        Helpers::json(['ok' => false, 'message' => 'Format file tidak didukung.'], 422);
    }
    $dir = public_path('uploads/media');
    if (! is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $name = 'up-' . date('Ymd-His') . '-' . Helpers::randomHex(4) . '.' . $ext;
    move_uploaded_file($_FILES['file']['tmp_name'], $dir . DIRECTORY_SEPARATOR . $name);
    Helpers::json(['ok' => true, 'url' => '/uploads/media/' . $name, 'name' => basename((string) $_FILES['file']['name'])]);
}

if ($method === 'GET' && preg_match('#^/api/generations/(\d+)/status$#', $uriPath, $m)) {
    if (! $user) {
        Helpers::json(['ok' => false, 'message' => 'Unauthorized'], 401);
    }
    Helpers::json(MultiProviderAiService::pollGeneration((int) $m[1], (int) $user['id'], ($user['role'] ?? '') === 'admin'));
}

// =========================================================================
// TOP-UP & PAYMENT ROUTES
// =========================================================================
if ($uriPath === '/topup') {
    if (! $user) {
        redirectTo('/login');
    }
    $pdo = Database::pdo();
    $packages = $pdo->query('SELECT * FROM packages WHERE is_active = 1 ORDER BY sort_order ASC')->fetchAll();
    $txStmt = $pdo->prepare('SELECT * FROM transactions WHERE user_id = ? ORDER BY id DESC LIMIT 20');
    $txStmt->execute([(int) $user['id']]);
    $transactions = $txStmt->fetchAll();

    $activeOrder = null;
    if (! empty($_GET['order'])) {
        $oStmt = $pdo->prepare('SELECT * FROM transactions WHERE order_code = ? AND user_id = ?');
        $oStmt->execute([(string) $_GET['order'], (int) $user['id']]);
        $activeOrder = $oStmt->fetch() ?: null;
    }

    $flash = (string) ($_SESSION['ambonai_flash'] ?? '');
    $error = (string) ($_SESSION['ambonai_error'] ?? '');
    unset($_SESSION['ambonai_flash'], $_SESSION['ambonai_error']);

    renderPage('topup', 'Top-Up Kredit', 'topup', [
        'packages' => $packages,
        'transactions' => $transactions,
        'activeOrder' => $activeOrder,
        'flash' => $flash,
        'error' => $error,
    ]);
}

if ($method === 'POST' && $uriPath === '/topup/create') {
    if (! $user || ! Helpers::verifyCsrf()) {
        redirectTo('/topup');
    }
    $res = PaymentService::createOrder($user, (int) ($_POST['package_id'] ?? 0), (string) ($_POST['payment_method'] ?? 'qris'));
    if (! ($res['ok'] ?? false)) {
        $_SESSION['ambonai_error'] = $res['message'] ?? 'Gagal membuat tagihan.';
        redirectTo('/topup');
    }
    redirectTo('/topup?order=' . rawurlencode((string) $res['order_code']));
}

if ($method === 'POST' && $uriPath === '/topup/proof') {
    if (! $user || ! Helpers::verifyCsrf()) {
        redirectTo('/topup');
    }
    $orderCode = trim((string) ($_POST['order_code'] ?? ''));
    if ($orderCode !== '' && ! empty($_FILES['proof']['tmp_name'])) {
        $ext = strtolower(pathinfo((string) $_FILES['proof']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'pdf'], true)) {
            $dir = public_path('uploads/proofs');
            if (! is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            $fname = 'proof-' . preg_replace('/[^A-Za-z0-9\-]/', '', $orderCode) . '-' . Helpers::randomHex(3) . '.' . $ext;
            move_uploaded_file($_FILES['proof']['tmp_name'], $dir . DIRECTORY_SEPARATOR . $fname);
            Database::pdo()->prepare('UPDATE transactions SET payment_proof = ? WHERE order_code = ? AND user_id = ?')
                ->execute(['/uploads/proofs/' . $fname, $orderCode, (int) $user['id']]);
            $_SESSION['ambonai_flash'] = 'Bukti transfer berhasil diunggah! Admin akan segera menyetujui & mengisi saldo Anda.';
        }
    }
    redirectTo('/topup?order=' . rawurlencode($orderCode));
}

// =========================================================================
// ADMIN PANEL ROUTES
// =========================================================================
if (str_starts_with($uriPath, '/admin')) {
    if (! $user || ($user['role'] ?? '') !== 'admin') {
        redirectTo('/login');
    }
    $pdo = Database::pdo();

    if ($method === 'POST' && $uriPath === '/admin/settings' && Helpers::verifyCsrf()) {
        $fields = [
            'brand_name', 'profit_margin_pct', 'welcome_bonus_idr',
            'fal_api_key', 'aiport_api_key', 'ffmpeg_path', 'local_render_cost_idr',
            'self_hosted_api_url', 'self_hosted_api_key', 'self_hosted_cost_idr',
            'google_client_id', 'google_client_secret', 'google_redirect_uri', 'admin_google_email',
            'payment_gateway', 'manual_bank_account', 'manual_ovo_number',
            'tripay_api_key', 'tripay_private_key', 'tripay_merchant_code',
            'midtrans_server_key', 'midtrans_mode',
        ];
        foreach ($fields as $f) {
            if (array_key_exists($f, $_POST)) {
                Helpers::setSetting($f, trim((string) $_POST[$f]));
            }
        }
        if (! empty($_FILES['manual_qris_file']['tmp_name'])) {
            $ext = strtolower(pathinfo((string) $_FILES['manual_qris_file']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $dir = public_path('uploads/qris');
                if (! is_dir($dir)) {
                    @mkdir($dir, 0755, true);
                }
                $fname = 'qris-' . Helpers::randomHex(4) . '.' . $ext;
                move_uploaded_file($_FILES['manual_qris_file']['tmp_name'], $dir . DIRECTORY_SEPARATOR . $fname);
                Helpers::setSetting('manual_qris_image', '/uploads/qris/' . $fname);
            }
        }
        $_SESSION['ambonai_flash'] = 'Pengaturan brand, API Key, & Payment Gateway berhasil disimpan!';
        redirectTo('/admin');
    }

    if ($method === 'POST' && $uriPath === '/admin/local-api-regen' && Helpers::verifyCsrf()) {
        LocalStudioApiService::regenerateApiKey();
        $_SESSION['ambonai_flash'] = 'API Key Lokal baru berhasil dibuat!';
        redirectTo('/admin');
    }

    if ($method === 'POST' && $uriPath === '/admin/tx-approve' && Helpers::verifyCsrf()) {
        $code = trim((string) ($_POST['order_code'] ?? ''));
        if (PaymentService::markOrderPaid($code, 'ADMIN-MANUAL')) {
            $_SESSION['ambonai_flash'] = "Transaksi {$code} disetujui dan saldo kredit otomatis masuk ke akun pengguna!";
        }
        redirectTo('/admin');
    }

    if ($method === 'POST' && $uriPath === '/admin/user-credit' && Helpers::verifyCsrf()) {
        $uid = (int) ($_POST['user_id'] ?? 0);
        $add = (int) ($_POST['add_credits'] ?? 0);
        if ($uid > 0 && $add !== 0) {
            $pdo->prepare('UPDATE users SET credits_idr = MAX(0, credits_idr + ?) WHERE id = ?')->execute([$add, $uid]);
            $_SESSION['ambonai_flash'] = 'Saldo pengguna #' . $uid . ' berhasil diperbarui (' . Helpers::formatRp($add) . ').';
        }
        redirectTo('/admin');
    }

    $stats = [
        'users' => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
        'generations' => (int) $pdo->query('SELECT COUNT(*) FROM generations')->fetchColumn(),
        'revenue_idr' => (int) $pdo->query("SELECT COALESCE(SUM(amount_idr), 0) FROM transactions WHERE status = 'paid'")->fetchColumn(),
    ];
    $pendingTx = $pdo->query("SELECT t.*, u.name AS user_name, u.email AS user_email FROM transactions t JOIN users u ON u.id = t.user_id WHERE t.status = 'pending' ORDER BY t.id DESC")->fetchAll();
    $usersList = $pdo->query('SELECT id, name, email, role, credits_idr, created_at FROM users ORDER BY id DESC LIMIT 50')->fetchAll();

    $flash = (string) ($_SESSION['ambonai_flash'] ?? '');
    unset($_SESSION['ambonai_flash']);

    renderPage('admin', 'Panel Admin', 'admin', [
        'stats' => $stats,
        'pendingTx' => $pendingTx,
        'usersList' => $usersList,
        'ffmpegReady' => FfmpegService::isAvailable(),
        'ffmpegBinary' => FfmpegService::binary(),
        'localApiKey' => LocalStudioApiService::apiKey(),
        'appBaseUrl' => Helpers::appBaseUrl(),
        'selfHostedHealth' => SelfHostedAiService::health(),
        'googleConfigured' => GoogleAuthService::isConfigured(),
        'googleRedirectUri' => GoogleAuthService::redirectUri(),
        'flash' => $flash,
    ]);
}

http_response_code(404);
echo '404 — Halaman tidak ditemukan di AmbonAI Creative.';
