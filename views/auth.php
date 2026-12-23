<?php
/** @var string $authMode */
/** @var string $error */
/** @var array $settings */
/** @var bool $googleConfigured */

use AmbonAI\Helpers;

$isRegister = $authMode === 'register';
$brandName = $settings['brand_name'] ?? 'Amboina Creative';
$googleOrigin = $isRegister ? 'register' : 'login';
?>
<section class="container" style="max-width:460px;padding:48px 20px;">
    <div class="card" style="padding:26px;">
        <div style="text-align:center;margin-bottom:20px;">
            <span class="badge"><?= $isRegister ? '✨ Buat Akun Baru' : '🔐 Masuk Akun' ?></span>
            <h1 style="margin:10px 0 6px;font-size:24px;">
                <?= $isRegister ? 'Daftar di ' . Helpers::e($brandName) : 'Masuk ke Studio AI' ?>
            </h1>
            <p style="margin:0;font-size:13px;color:var(--muted);">
                <?= $isRegister
                    ? 'Langsung dapat bonus kredit ' . Helpers::formatRp((int) ($settings['welcome_bonus_idr'] ?? 5000)) . ' untuk uji coba.'
                    : 'Kelola proyek Video AI, Gambar 4K, dan saldo kredit Anda.' ?>
            </p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-err"><?= Helpers::e($error) ?></div>
        <?php endif; ?>

        <!-- Masuk / Daftar dengan Google Anda -->
        <a href="/auth/google?origin=<?= Helpers::e($googleOrigin) ?>" class="btn-google">
            <svg width="20" height="20" viewBox="0 0 48 48" aria-hidden="true">
                <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>
                <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>
                <path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/>
                <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>
            </svg>
            <span><?= $isRegister ? 'Daftar & Masuk dengan Google Anda' : 'Masuk dengan Google Anda' ?></span>
        </a>

        <div style="display:flex;align-items:center;gap:10px;margin:18px 0 16px;color:var(--subtle);font-size:12px;">
            <span style="flex:1;height:1px;background:var(--border);"></span>
            <span><?= $isRegister ? 'atau daftar dengan nama & password' : 'atau masuk dengan nama/email & password' ?></span>
            <span style="flex:1;height:1px;background:var(--border);"></span>
        </div>

        <form method="POST" action="<?= $isRegister ? '/register' : '/login' ?>" style="display:grid;gap:14px;" autocomplete="off">
            <input type="hidden" name="_token" value="<?= Helpers::e(Helpers::csrfToken()) ?>">

            <?php if ($isRegister): ?>
                <div>
                    <label class="field-label">Nama Lengkap / Nama Studio</label>
                    <input type="text" name="name" required placeholder="Contoh: Redaksi Ambon Creative">
                </div>

                <div>
                    <label class="field-label">Email</label>
                    <input type="email" name="email" required placeholder="nama@domain.com">
                </div>
            <?php else: ?>
                <div>
                    <label class="field-label">Nama atau Email</label>
                    <input type="text" name="email" required placeholder="Nama akun atau nama@domain.com" autocomplete="username">
                </div>
            <?php endif; ?>

            <div>
                <label class="field-label">Password</label>
                <input type="password" name="password" required minlength="6" placeholder="Minimal 6 karakter" autocomplete="<?= $isRegister ? 'new-password' : 'current-password' ?>">
            </div>

            <button type="submit" class="btn btn-primary" style="width:100%;padding:12px;">
                <?= $isRegister ? '✨ Daftar & Masuk Studio' : '⚡ Masuk ke Studio AI' ?>
            </button>
        </form>

        <div style="text-align:center;margin-top:16px;font-size:13px;color:var(--muted);">
            <?php if ($isRegister): ?>
                Sudah punya akun? <a href="/login" style="color:var(--coral);font-weight:800;">Masuk di sini</a>
            <?php else: ?>
                Belum punya akun? <a href="/register" style="color:var(--coral);font-weight:800;">Daftar gratis</a>
            <?php endif; ?>
        </div>
    </div>
</section>
