<?php
/** @var string $pageTitle */
/** @var string $activeNav */
/** @var string $contentHtml */
/** @var ?array $user */
/** @var array $settings */

use AmbonAI\Helpers;

$brandName = $settings['brand_name'] ?? 'Ambon Creative';
$isDarkShell = in_array($activeNav, ['home', 'studio'], true);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= Helpers::e(Helpers::csrfToken()) ?>">
    <title><?= Helpers::e($pageTitle) ?> — <?= Helpers::e($brandName) ?></title>
    <link rel="stylesheet" href="/assets/app.css?v=<?= @filemtime(__DIR__ . '/../public/assets/app.css') ?: '20261223' ?>">
</head>
<body class="<?= $isDarkShell ? 'home-dark-body' : '' ?>">
<?php if ($isDarkShell): ?>
    <?= $contentHtml ?>
<?php else: ?>
    <header class="nav">
        <div class="container nav-inner">
            <div style="display:flex;align-items:center;gap:28px;flex-wrap:wrap;">
                <a href="/" class="brand">
                    <span class="brand-mark" aria-hidden="true">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none">
                            <path d="M12 2L14.8 9.2L22 12L14.8 14.8L12 22L9.2 14.8L2 12L9.2 9.2L12 2Z" fill="#ffffff"/>
                        </svg>
                    </span>
                    <span><?= Helpers::e($brandName) ?></span>
                </a>

                <nav class="nav-menu">
                    <a href="/#fitur-unggulan" class="nav-link">10 Fitur AI</a>
                    <a href="/studio" class="nav-link <?= $activeNav === 'studio' ? 'active' : '' ?>">Studio</a>
                    <a href="/#paket-harga" class="nav-link <?= $activeNav === 'topup' ? 'active' : '' ?>">Harga</a>
                    <a href="/studio?tab=image" class="nav-link">Gambar 4K</a>
                    <?php if ($user && ($user['role'] ?? '') === 'admin'):
                        $secAlerts = \AmbonAI\Services\SecurityService::unreadAlertCount();
                    ?>
                        <a href="/admin" class="nav-link <?= $activeNav === 'admin' ? 'active' : '' ?>" style="color:var(--coral);font-weight:800;">
                            Panel Admin<?php if ($secAlerts > 0): ?> <span style="background:#dc2626;color:#fff;padding:1px 7px;border-radius:999px;font-size:11px;margin-left:4px;">🚨 <?= $secAlerts ?></span><?php endif; ?>
                        </a>
                    <?php endif; ?>
                </nav>
            </div>

            <div class="nav-right">
                <span class="lang-pill">ID</span>
                <?php if ($user): ?>
                    <a href="/topup" class="credit-pill" title="Saldo Kredit Anda">
                        <span>⚡</span>
                        <span id="navCreditValue"><?= Helpers::formatRp((int) $user['credits_idr']) ?></span>
                    </a>
                    <?php if (! empty($user['avatar_url'])): ?>
                        <img src="<?= Helpers::e((string) $user['avatar_url']) ?>" alt="<?= Helpers::e((string) $user['name']) ?>" class="nav-avatar" referrerpolicy="no-referrer">
                    <?php endif; ?>
                    <a href="/studio" class="btn btn-primary btn-sm">Buka Studio →</a>
                    <form method="POST" action="/logout" style="margin:0;">
                        <input type="hidden" name="_token" value="<?= Helpers::e(Helpers::csrfToken()) ?>">
                        <button type="submit" class="btn btn-secondary btn-sm">Keluar</button>
                    </form>
                <?php else: ?>
                    <a href="/login" class="btn btn-google-nav btn-sm">
                        <svg width="15" height="15" viewBox="0 0 48 48" aria-hidden="true">
                            <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>
                            <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>
                            <path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/>
                            <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>
                        </svg>
                        <span>Masuk dengan Google</span>
                    </a>
                    <a href="/register" class="btn btn-primary btn-sm" style="padding:8px 16px;">Mulai gratis →</a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <main>
        <?= $contentHtml ?>
    </main>

    <footer class="footer">
        <div class="container">
            <strong><?= Helpers::e($brandName) ?></strong> — Platform Studio Teks, Gambar 4K, Video, Avatar &amp; Suara AI Multi-Engine.<br>
            Top-up Rupiah via QRIS &amp; OVO • Tanpa biaya bulanan • Siap VPS Tahunan Linux + FFmpeg.
        </div>
    </footer>
<?php endif; ?>
</body>
</html>
