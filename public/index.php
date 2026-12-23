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
use AmbonAI\Services\ElevenLabsService;
use AmbonAI\Services\FfmpegService;
use AmbonAI\Services\GoogleAuthService;
use AmbonAI\Services\LocalStudioApiService;
use AmbonAI\Services\ModelCatalog;
use AmbonAI\Services\MultiProviderAiService;
use AmbonAI\Services\PaymentService;
use AmbonAI\Services\SecurityService;
use AmbonAI\Services\SelfHostedAiService;
use AmbonAI\Services\VoiceTtsService;

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$uriPath = rtrim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/') ?: '/';

// =========================================================================
// PERIMETER SECURITY: IP BLOCKLIST & INTRUSION PROBE DETECTION
// =========================================================================
if ($blockedRow = SecurityService::isIpBlocked()) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo '403 Forbidden — Akses IP Anda diblokir oleh sistem keamanan Ambon Creative.';
    exit;
}

if (SecurityService::detectSuspiciousRequest($uriPath)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo '403 Forbidden — Permintaan mencurigakan ditolak dan dicatat oleh sistem keamanan.';
    exit;
}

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
        SecurityService::logAndAlert('invalid_api_key', 'medium', '/api/v1/render-video', 'Percobaan akses REST API video dengan API Key tidak valid.', null, false);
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
            $rate = SecurityService::checkLoginRateLimit($identity);
            if (! ($rate['allowed'] ?? true)) {
                http_response_code(429);
                $error = (string) ($rate['message'] ?? 'Terlalu banyak percobaan login.');
            } elseif ($identity === '' || $pass === '') {
                $error = 'Isi email/nama dan password Anda.';
            } else {
                $stmt = Database::pdo()->prepare('SELECT * FROM users WHERE LOWER(email) = LOWER(?) OR LOWER(name) = LOWER(?)');
                $stmt->execute([$identity, $identity]);
                $candidates = $stmt->fetchAll();
                $found = null;
                $targetsAdmin = false;
                foreach ($candidates as $candidate) {
                    if (($candidate['role'] ?? '') === 'admin') {
                        $targetsAdmin = true;
                    }
                    if (password_verify($pass, (string) $candidate['password_hash'])) {
                        $found = $candidate;
                        break;
                    }
                }
                if ($found) {
                    Helpers::establishSession($found);
                    SecurityService::recordSuccessfulLogin($found, 'password');
                    redirectTo(($found['role'] ?? '') === 'admin' ? '/admin' : '/studio');
                }
                if (str_contains(strtolower($identity), 'admin')) {
                    $targetsAdmin = true;
                }
                SecurityService::recordFailedLogin($identity, $targetsAdmin);
                $rem = max(0, (int) ($rate['remaining'] ?? 1) - 1);
                $error = $rem > 0
                    ? "Nama/email atau password salah. Sisa percobaan: {$rem}x sebelum IP dikunci otomatis."
                    : 'Nama/email atau password salah. Percobaan berikutnya akan mengunci IP Anda.';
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
            if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 8 || ! preg_match('/[A-Za-z]/', $pass) || ! preg_match('/[0-9]/', $pass)) {
                $error = 'Isi nama, email valid, dan password kuat minimal 8 karakter (kombinasi huruf dan angka).';
            } else {
                $pdo = Database::pdo();
                $exists = $pdo->prepare('SELECT id FROM users WHERE email = ?');
                $exists->execute([$email]);
                if ($exists->fetch()) {
                    $error = 'Email tersebut sudah terdaftar. Silakan masuk.';
                } else {
                    $bonus = max(0, (int) Helpers::setting('welcome_bonus_idr', '5000'));
                    $pdo->prepare('INSERT INTO users (name, email, password_hash, role, credits_idr, session_version, created_at) VALUES (?, ?, ?, ?, ?, 1, ?)')
                        ->execute([$name, $email, SecurityService::hashPassword($pass), 'user', $bonus, gmdate('Y-m-d H:i:s')]);
                    $newId = (int) $pdo->lastInsertId();
                    Helpers::establishSession(['id' => $newId, 'email' => $email, 'role' => 'user', 'session_version' => 1]);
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
    if (Helpers::verifyCsrf()) {
        $_SESSION = [];
        session_destroy();
    }
    redirectTo('/');
}

// =========================================================================
// PUBLIC LANDING PAGE
// =========================================================================
if (in_array($method, ['GET', 'HEAD'], true) && $uriPath === '/') {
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
        'elevenVoices' => ElevenLabsService::allVoices(),
        'elevenConfigured' => ElevenLabsService::isConfigured(),
        'voiceClones' => VoiceTtsService::userClones((int) $user['id']),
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
    $voiceId = (string) ($in['voice_id'] ?? 'nadya_news');
    $text = (string) ($in['text'] ?? '');

    if (str_starts_with($voiceId, 'eleven:')) {
        $elRes = ElevenLabsService::synthesizeToFile(
            $text,
            $voiceId,
            ! empty($in['eleven_model_id']) ? (string) $in['eleven_model_id'] : null,
            isset($in['eleven_stability']) ? (float) $in['eleven_stability'] : 0.55,
            isset($in['eleven_similarity']) ? (float) $in['eleven_similarity'] : 0.80,
            isset($in['eleven_style']) ? (float) $in['eleven_style'] : 0.20
        );
        if (! ($elRes['ok'] ?? false)) {
            Helpers::json(['ok' => false, 'message' => (string) ($elRes['message'] ?? 'ElevenLabs gagal membuat audio.')], 422);
        }
        Helpers::json(['ok' => true, 'audio_url' => $elRes['audio_url'], 'provider' => 'elevenlabs']);
    }

    $audioUrl = VoiceTtsService::synthesizeToFile($text, $voiceId, (int) $user['id']);
    if (! $audioUrl) {
        Helpers::json(['ok' => false, 'message' => 'Gagal membuat audio narasi.'], 500);
    }
    Helpers::json(['ok' => true, 'audio_url' => $audioUrl, 'provider' => 'studio']);
}

// Voice Cloning CRUD (upload 5-30s voice sample for video & audio studio + optional ElevenLabs Instant Clone)
if ($method === 'POST' && $uriPath === '/api/voice-clones') {
    if (! $user) {
        Helpers::json(['ok' => false, 'message' => 'Silakan masuk terlebih dahulu.'], 401);
    }
    if (! Helpers::verifyCsrf()) {
        Helpers::json(['ok' => false, 'message' => 'Token CSRF tidak valid.'], 419);
    }
    $name = trim((string) ($_POST['name'] ?? ''));
    $gender = strtolower(trim((string) ($_POST['gender'] ?? 'female'))) === 'male' ? 'male' : 'female';
    if ($name === '') {
        Helpers::json(['ok' => false, 'message' => 'Nama profil suara kloning wajib diisi.'], 422);
    }
    if (empty($_FILES['audio']['tmp_name'])) {
        Helpers::json(['ok' => false, 'message' => 'Unggah sampel rekaman suara (MP3/WAV/M4A/OGG, 5-30 detik).'], 422);
    }
    $ext = strtolower(pathinfo((string) ($_FILES['audio']['name'] ?? ''), PATHINFO_EXTENSION));
    if (! in_array($ext, ['mp3', 'wav', 'm4a', 'ogg', 'webm'], true)) {
        Helpers::json(['ok' => false, 'message' => 'Format audio tidak didukung. Gunakan MP3, WAV, M4A, atau OGG.'], 422);
    }
    $dir = public_path('uploads/media');
    if (! is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $fname = 'vc-' . date('Ymd-His') . '-' . Helpers::randomHex(4) . '.' . $ext;
    $absPath = $dir . DIRECTORY_SEPARATOR . $fname;
    move_uploaded_file($_FILES['audio']['tmp_name'], $absPath);
    $relUrl = '/uploads/media/' . $fname;

    // If ElevenLabs API Key is configured, automatically create an Instant Voice Clone too!
    $elVoiceId = null;
    if (ElevenLabsService::isConfigured()) {
        $elClone = ElevenLabsService::instantVoiceClone($name, $absPath);
        if (($elClone['ok'] ?? false) && ! empty($elClone['voice_id'])) {
            $elVoiceId = (string) $elClone['voice_id'];
        }
    }

    $pdo = Database::pdo();
    $now = gmdate('Y-m-d H:i:s');
    $pdo->prepare('INSERT INTO voice_clones (user_id, name, gender, sample_url, elevenlabs_voice_id, created_at) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([(int) $user['id'], mb_substr($name, 0, 100), $gender, $relUrl, $elVoiceId, $now]);
    $newId = (int) $pdo->lastInsertId();

    Helpers::json([
        'ok' => true,
        'clone' => [
            'id' => $newId,
            'name' => mb_substr($name, 0, 100),
            'gender' => $gender,
            'sample_url' => $relUrl,
            'elevenlabs_cloned' => $elVoiceId !== null,
        ],
    ]);
}

if ($method === 'POST' && preg_match('#^/api/voice-clones/(\d+)/delete$#', $uriPath, $m)) {
    if (! $user) {
        Helpers::json(['ok' => false, 'message' => 'Unauthorized'], 401);
    }
    if (! Helpers::verifyCsrf()) {
        Helpers::json(['ok' => false, 'message' => 'CSRF invalid'], 419);
    }
    $cid = (int) $m[1];
    $clone = VoiceTtsService::findClone($cid, (int) $user['id'], ($user['role'] ?? '') === 'admin');
    if (! $clone) {
        Helpers::json(['ok' => false, 'message' => 'Profil suara tidak ditemukan.'], 404);
    }
    if (! empty($clone['elevenlabs_voice_id'])) {
        ElevenLabsService::deleteVoice((string) $clone['elevenlabs_voice_id']);
    }
    $sampleRel = (string) ($clone['sample_url'] ?? '');
    if (str_starts_with($sampleRel, '/uploads/')) {
        $abs = public_path(ltrim($sampleRel, '/'));
        if (is_file($abs)) {
            @unlink($abs);
        }
    }
    Database::pdo()->prepare('DELETE FROM voice_clones WHERE id = ?')->execute([$cid]);
    Helpers::json(['ok' => true, 'id' => $cid]);
}

// Delete single generation item from Riwayat Generatif / Galeri Saya
if ($method === 'POST' && preg_match('#^/api/generations/(\d+)/delete$#', $uriPath, $m)) {
    if (! $user) {
        Helpers::json(['ok' => false, 'message' => 'Unauthorized'], 401);
    }
    if (! Helpers::verifyCsrf()) {
        Helpers::json(['ok' => false, 'message' => 'CSRF invalid'], 419);
    }
    $genId = (int) $m[1];
    $pdo = Database::pdo();
    $stmt = $pdo->prepare('SELECT * FROM generations WHERE id = ? LIMIT 1');
    $stmt->execute([$genId]);
    $row = $stmt->fetch();
    if (! $row || ((int) $row['user_id'] !== (int) $user['id'] && ($user['role'] ?? '') !== 'admin')) {
        Helpers::json(['ok' => false, 'message' => 'Riwayat render tidak ditemukan.'], 404);
    }
    foreach (['local_file_url', 'tts_audio_url'] as $col) {
        $rel = (string) ($row[$col] ?? '');
        if (str_starts_with($rel, '/uploads/')) {
            $abs = public_path(ltrim($rel, '/'));
            if (is_file($abs)) {
                @unlink($abs);
            }
        }
    }
    $pdo->prepare('DELETE FROM generations WHERE id = ?')->execute([$genId]);
    Helpers::json(['ok' => true, 'id' => $genId]);
}

// Clear user's generation history (all or failed/stuck only)
if ($method === 'POST' && $uriPath === '/api/generations/clear') {
    if (! $user) {
        Helpers::json(['ok' => false, 'message' => 'Unauthorized'], 401);
    }
    if (! Helpers::verifyCsrf()) {
        Helpers::json(['ok' => false, 'message' => 'CSRF invalid'], 419);
    }
    $in = Helpers::jsonInput();
    $onlyFailed = ! empty($in['only_failed']);
    $pdo = Database::pdo();
    $sql = $onlyFailed
        ? "SELECT id, local_file_url, tts_audio_url FROM generations WHERE user_id = ? AND status != 'completed'"
        : 'SELECT id, local_file_url, tts_audio_url FROM generations WHERE user_id = ?';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([(int) $user['id']]);
    $rows = $stmt->fetchAll();
    foreach ($rows as $row) {
        foreach (['local_file_url', 'tts_audio_url'] as $col) {
            $rel = (string) ($row[$col] ?? '');
            if (str_starts_with($rel, '/uploads/')) {
                $abs = public_path(ltrim($rel, '/'));
                if (is_file($abs)) {
                    @unlink($abs);
                }
            }
        }
    }
    if ($onlyFailed) {
        $pdo->prepare("DELETE FROM generations WHERE user_id = ? AND status != 'completed'")->execute([(int) $user['id']]);
    } else {
        $pdo->prepare('DELETE FROM generations WHERE user_id = ?')->execute([(int) $user['id']]);
    }
    Helpers::json(['ok' => true, 'deleted' => count($rows)]);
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
        SecurityService::recordUnauthorizedAdminAccess($user, $uriPath);
        redirectTo('/login');
    }
    $pdo = Database::pdo();

    if ($method === 'POST' && $uriPath === '/admin/security/password' && Helpers::verifyCsrf()) {
        $currentPass = (string) ($_POST['current_password'] ?? '');
        $newEmail = strtolower(trim((string) ($_POST['new_email'] ?? $user['email'])));
        $newPass = (string) ($_POST['new_password'] ?? '');
        $confirmPass = (string) ($_POST['confirm_password'] ?? '');

        $pStmt = $pdo->prepare('SELECT password_hash, session_version FROM users WHERE id = ?');
        $pStmt->execute([(int) $user['id']]);
        $row = $pStmt->fetch();

        if (! $row || ! password_verify($currentPass, (string) $row['password_hash'])) {
            $_SESSION['ambonai_admin_error'] = 'Password Admin saat ini salah. Penggantian dibatalkan.';
            redirectTo('/admin#keamanan');
        }
        if (! filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            $_SESSION['ambonai_admin_error'] = 'Format email Admin baru tidak valid.';
            redirectTo('/admin#keamanan');
        }
        if ($newPass !== $confirmPass) {
            $_SESSION['ambonai_admin_error'] = 'Konfirmasi password baru tidak cocok.';
            redirectTo('/admin#keamanan');
        }
        $checkStrong = SecurityService::validateStrongPassword($newPass);
        if (! ($checkStrong['ok'] ?? false)) {
            $_SESSION['ambonai_admin_error'] = (string) $checkStrong['message'];
            redirectTo('/admin#keamanan');
        }

        // Verify email uniqueness if changed
        if ($newEmail !== strtolower((string) $user['email'])) {
            $dup = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = LOWER(?) AND id != ?');
            $dup->execute([$newEmail, (int) $user['id']]);
            if ($dup->fetch()) {
                $_SESSION['ambonai_admin_error'] = 'Email tersebut sudah digunakan oleh akun lain.';
                redirectTo('/admin#keamanan');
            }
        }

        $nextVer = (int) ($row['session_version'] ?? 1) + 1;
        $pdo->prepare('UPDATE users SET email = ?, password_hash = ?, session_version = ? WHERE id = ?')
            ->execute([$newEmail, SecurityService::hashPassword($newPass), $nextVer, (int) $user['id']]);

        $user['email'] = $newEmail;
        $user['session_version'] = $nextVer;
        Helpers::establishSession($user);
        SecurityService::logAndAlert(
            'admin_password_changed',
            'info',
            $newEmail,
            'Password & sesi Admin berhasil diperbarui. Seluruh sesi perangkat lain otomatis dikeluarkan.',
            (int) $user['id'],
            true
        );
        $_SESSION['ambonai_flash'] = '✓ Password Admin berhasil diganti dengan enkripsi kuat! Semua perangkat lain otomatis keluar.';
        redirectTo('/admin#keamanan');
    }

    if ($method === 'POST' && $uriPath === '/admin/security/logout-all' && Helpers::verifyCsrf()) {
        $nextVer = (int) ($user['session_version'] ?? 1) + 1;
        $pdo->prepare('UPDATE users SET session_version = ? WHERE id = ?')->execute([$nextVer, (int) $user['id']]);
        $user['session_version'] = $nextVer;
        Helpers::establishSession($user);
        SecurityService::logAndAlert('admin_logout_all', 'info', (string) $user['email'], 'Admin memutus paksa seluruh sesi perangkat lain.', (int) $user['id'], false);
        $_SESSION['ambonai_flash'] = '✓ Semua sesi Admin di perangkat lain berhasil dikeluarkan paksa!';
        redirectTo('/admin#keamanan');
    }

    if ($method === 'POST' && $uriPath === '/admin/security/settings' && Helpers::verifyCsrf()) {
        $secFields = [
            'security_alert_email',
            'security_telegram_bot_token',
            'security_telegram_chat_id',
            'security_webhook_url',
            'security_max_attempts',
            'security_lockout_minutes',
        ];
        foreach ($secFields as $sf) {
            if (array_key_exists($sf, $_POST)) {
                Helpers::setSetting($sf, trim((string) $_POST[$sf]));
            }
        }
        Helpers::setSetting('security_alert_on_new_ip', ! empty($_POST['security_alert_on_new_ip']) ? '1' : '0');
        $_SESSION['ambonai_flash'] = '✓ Pengaturan notifikasi penyusup & proteksi brute-force berhasil disimpan!';
        redirectTo('/admin#keamanan');
    }

    if ($method === 'POST' && $uriPath === '/admin/security/test-alert' && Helpers::verifyCsrf()) {
        $ok = SecurityService::dispatchExternalAlert(
            'test_security_alert',
            'high',
            (string) $user['email'],
            'Ini adalah notifikasi UJI COBA dari sistem deteksi penyusup Ambon Creative. Jika pesan ini masuk, notifikasi akses ilegal Anda sudah AKTIF 100%!',
            SecurityService::clientIp(),
            SecurityService::userAgent(),
            gmdate('Y-m-d H:i:s')
        );
        if ($ok) {
            $_SESSION['ambonai_flash'] = '✓ Tes notifikasi keamanan BERHASIL dikirim ke saluran aktif Anda (Telegram / Email / Webhook)!';
        } else {
            $_SESSION['ambonai_admin_error'] = 'Belum ada saluran notifikasi eksternal yang berhasil menerima tes. Isi minimal Email Admin atau Telegram Bot Token + Chat ID lalu Simpan terlebih dahulu.';
        }
        redirectTo('/admin#keamanan');
    }

    if ($method === 'POST' && $uriPath === '/admin/security/block-ip' && Helpers::verifyCsrf()) {
        $ip = trim((string) ($_POST['ip_address'] ?? ''));
        $reason = trim((string) ($_POST['reason'] ?? 'Diblokir manual oleh Admin'));
        if ($ip === SecurityService::clientIp()) {
            $_SESSION['ambonai_admin_error'] = 'Tidak bisa memblokir IP Anda sendiri (' . $ip . ').';
        } elseif (filter_var($ip, FILTER_VALIDATE_IP)) {
            SecurityService::blockIp($ip, $reason, null);
            $_SESSION['ambonai_flash'] = "✓ IP {$ip} berhasil diblokir permanen dari website!";
        }
        redirectTo('/admin#keamanan');
    }

    if ($method === 'POST' && $uriPath === '/admin/security/unblock-ip' && Helpers::verifyCsrf()) {
        $ip = trim((string) ($_POST['ip_address'] ?? ''));
        if ($ip !== '') {
            SecurityService::unblockIp($ip);
            $_SESSION['ambonai_flash'] = "✓ Blokir IP {$ip} telah dibuka.";
        }
        redirectTo('/admin#keamanan');
    }

    if ($method === 'POST' && $uriPath === '/admin/security/mark-read' && Helpers::verifyCsrf()) {
        SecurityService::markAllRead();
        $_SESSION['ambonai_flash'] = '✓ Seluruh notifikasi keamanan ditandai sudah dibaca.';
        redirectTo('/admin#keamanan');
    }

    if ($method === 'POST' && $uriPath === '/admin/settings' && Helpers::verifyCsrf()) {
        $fields = [
            'brand_name', 'profit_margin_pct', 'welcome_bonus_idr',
            'fal_api_key', 'aiport_api_key', 'ffmpeg_path', 'local_render_cost_idr',
            'elevenlabs_api_key', 'elevenlabs_model_id', 'elevenlabs_default_voice_id',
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
    $adminError = (string) ($_SESSION['ambonai_admin_error'] ?? '');
    unset($_SESSION['ambonai_flash'], $_SESSION['ambonai_admin_error']);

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
        'elevenConfigured' => ElevenLabsService::isConfigured(),
        'flash' => $flash,
        'adminError' => $adminError,
        'usingDefaultPass' => SecurityService::isUsingDefaultAdminPassword($user),
        'unreadSecurityAlerts' => SecurityService::unreadAlertCount(),
        'securityEvents' => SecurityService::recentEvents(30),
        'blockedIps' => SecurityService::blockedIps(),
        'currentIp' => SecurityService::clientIp(),
    ]);
}

http_response_code(404);
echo '404 — Halaman tidak ditemukan di AmbonAI Creative.';
