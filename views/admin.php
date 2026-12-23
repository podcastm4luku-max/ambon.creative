<?php
/** @var array $settings */
/** @var array $stats */
/** @var array $pendingTx */
/** @var array $usersList */
/** @var bool $ffmpegReady */
/** @var string $ffmpegBinary */
/** @var string $localApiKey */
/** @var string $appBaseUrl */
/** @var array $selfHostedHealth */
/** @var bool $googleConfigured */
/** @var string $googleRedirectUri */
/** @var string $flash */

use AmbonAI\Helpers;
?>
<section class="container" style="padding:26px 20px;">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:18px;">
        <div>
            <span class="badge badge-rose">👑 Panel Admin SaaS</span>
            <h1 style="margin:6px 0 0;font-size:26px;">Kontrol Penuh AmbonAI Creative</h1>
        </div>
        <span class="badge <?= $ffmpegReady ? 'badge-green' : 'badge-amber' ?>">
            <?= $ffmpegReady ? '✓ FFmpeg Server Aktif' : '⚠ FFmpeg Belum Terpasang (Pasang di VPS Linux)' ?>
        </span>
    </div>

    <?php if ($flash !== ''): ?>
        <div class="alert alert-ok"><?= Helpers::e($flash) ?></div>
    <?php endif; ?>

    <!-- KPI Stats -->
    <div class="grid grid-4" style="margin-bottom:22px;">
        <div class="card">
            <div style="font-size:12px;color:var(--muted);">Total Pengguna</div>
            <div style="font-size:28px;font-weight:900;margin-top:4px;"><?= (int) $stats['users'] ?></div>
        </div>
        <div class="card">
            <div style="font-size:12px;color:var(--muted);">Total Render AI</div>
            <div style="font-size:28px;font-weight:900;margin-top:4px;"><?= (int) $stats['generations'] ?></div>
        </div>
        <div class="card">
            <div style="font-size:12px;color:var(--muted);">Total Omzet Lunas</div>
            <div style="font-size:24px;font-weight:900;margin-top:4px;color:var(--emerald);"><?= Helpers::formatRp((int) $stats['revenue_idr']) ?></div>
        </div>
        <div class="card">
            <div style="font-size:12px;color:var(--muted);">Top-Up Pending</div>
            <div style="font-size:28px;font-weight:900;margin-top:4px;color:var(--coral);"><?= count($pendingTx) ?></div>
        </div>
    </div>

    <!-- Pending Top-Up Approvals -->
    <div class="card" style="margin-bottom:22px;">
        <h2 style="margin:0 0 12px;font-size:18px;">💳 Persetujuan Top-Up Manual / Pending</h2>
        <div style="overflow-x:auto;">
            <table>
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>User</th>
                        <th>Paket</th>
                        <th>Nominal</th>
                        <th>Kredit</th>
                        <th>Bukti</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($pendingTx)): ?>
                        <tr><td colspan="7" style="color:var(--muted);">Tidak ada transaksi pending.</td></tr>
                    <?php else: ?>
                        <?php foreach ($pendingTx as $tx): ?>
                            <tr>
                                <td><strong><?= Helpers::e((string) $tx['order_code']) ?></strong></td>
                                <td><?= Helpers::e((string) $tx['user_name']) ?><br><small style="color:var(--muted);"><?= Helpers::e((string) $tx['user_email']) ?></small></td>
                                <td><?= Helpers::e((string) $tx['package_name']) ?></td>
                                <td style="color:var(--coral);font-weight:800;"><?= Helpers::formatRp((int) $tx['amount_idr']) ?></td>
                                <td style="color:var(--emerald);font-weight:700;">+<?= Helpers::formatRp((int) $tx['credits_idr']) ?></td>
                                <td>
                                    <?php if (! empty($tx['payment_proof'])): ?>
                                        <a href="<?= Helpers::e((string) $tx['payment_proof']) ?>" target="_blank" class="btn btn-secondary btn-sm">Lihat Bukti</a>
                                    <?php else: ?>
                                        <span style="color:var(--muted);">Belum upload</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <form method="POST" action="/admin/tx-approve" style="display:inline;">
                                        <input type="hidden" name="_token" value="<?= Helpers::e(Helpers::csrfToken()) ?>">
                                        <input type="hidden" name="order_code" value="<?= Helpers::e((string) $tx['order_code']) ?>">
                                        <button type="submit" class="btn btn-emerald btn-sm">✓ Setujui &amp; Isi Saldo</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Settings Form: API Keys, Margin, Payment Gateway -->
    <form method="POST" action="/admin/settings" enctype="multipart/form-data" class="card" style="margin-bottom:22px;">
        <input type="hidden" name="_token" value="<?= Helpers::e(Helpers::csrfToken()) ?>">
        <h2 style="margin:0 0 14px;font-size:18px;">⚙️ Pengaturan Brand, API Keys Multi-Provider &amp; Payment Gateway</h2>

        <div class="grid grid-3" style="margin-bottom:14px;">
            <div>
                <label class="field-label">Nama Brand Website AI</label>
                <input type="text" name="brand_name" value="<?= Helpers::e($settings['brand_name'] ?? 'AmbonAI Creative') ?>">
            </div>
            <div>
                <label class="field-label">Margin Keuntungan Jual Kredit (%)</label>
                <input type="number" name="profit_margin_pct" min="0" max="300" value="<?= Helpers::e($settings['profit_margin_pct'] ?? '35') ?>">
            </div>
            <div>
                <label class="field-label">Bonus Kredit User Baru (Rp)</label>
                <input type="number" name="welcome_bonus_idr" min="0" value="<?= Helpers::e($settings['welcome_bonus_idr'] ?? '5000') ?>">
            </div>
        </div>

        <div class="grid grid-3" style="margin-bottom:14px;">
            <div>
                <label class="field-label">API Key fal.ai (Kling Video, Kling Avatar Pro, OmniHuman, FLUX)</label>
                <input type="password" name="fal_api_key" value="<?= Helpers::e($settings['fal_api_key'] ?? '') ?>" placeholder="fal_...">
            </div>
            <div>
                <label class="field-label">API Key AIport (Dreamina/Seedance, Minimax, GPT Image)</label>
                <input type="password" name="aiport_api_key" value="<?= Helpers::e($settings['aiport_api_key'] ?? '') ?>" placeholder="ak_...">
            </div>
            <div>
                <label class="field-label">Path FFmpeg Server (Otomatis Terdeteksi)</label>
                <input type="text" name="ffmpeg_path" value="<?= Helpers::e($settings['ffmpeg_path'] ?? 'ffmpeg') ?>" placeholder="ffmpeg">
                <div style="font-size:11px;color:var(--muted);margin-top:4px;word-break:break-all;">
                    Aktif: <code><?= Helpers::e($ffmpegBinary ?? 'ffmpeg') ?></code>
                </div>
            </div>
        </div>

        <hr style="border:0;border-top:1px solid var(--border);margin:18px 0;">

        <?php
        $shOk = ! empty($selfHostedHealth['ok']);
        $shGpu = (string) ($selfHostedHealth['gpu']['gpu_name'] ?? 'Offline');
        $shVram = (float) ($selfHostedHealth['gpu']['vram_gb'] ?? 0);
        ?>
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:12px;">
            <h3 style="margin:0;font-size:15.5px;">🤖 API AI Self-Hosted (Python FastAPI — SadTalker / Wav2Lip Lip-Sync &amp; Video AI)</h3>
            <span class="badge <?= $shOk ? 'badge-green' : 'badge-amber' ?>">
                <?= $shOk
                    ? '✓ Terhubung • ' . Helpers::e($shGpu) . ($shVram > 0 ? ' (' . $shVram . ' GB VRAM)' : '')
                    : '⚠ Server AI Python Belum Menyala (Jalankan ai-server/start-ai-server.bat atau Colab)' ?>
            </span>
        </div>

        <div class="grid grid-3" style="margin-bottom:14px;">
            <div>
                <label class="field-label">URL Server AI Python FastAPI (Lokal / Colab / RunPod)</label>
                <input type="text" name="self_hosted_api_url" value="<?= Helpers::e($settings['self_hosted_api_url'] ?? 'http://127.0.0.1:8100') ?>" placeholder="http://127.0.0.1:8100 atau https://xxxx.trycloudflare.com">
                <div style="font-size:11px;color:var(--muted);margin-top:4px;">
                    Bisa diisi <code>http://127.0.0.1:8100</code> (PC GTX 1650) atau URL tunnel <strong>Google Colab T4 16GB</strong>.
                </div>
            </div>
            <div>
                <label class="field-label">API Key Server AI Self-Hosted</label>
                <input type="password" name="self_hosted_api_key" value="<?= Helpers::e($settings['self_hosted_api_key'] ?? 'amboina-ai-secret-2026') ?>" placeholder="amboina-ai-secret-2026">
            </div>
            <div>
                <label class="field-label">Harga Render Self-Hosted (Rp — 0 = Gratis)</label>
                <input type="number" name="self_hosted_cost_idr" min="0" step="100" value="<?= Helpers::e($settings['self_hosted_cost_idr'] ?? '0') ?>">
            </div>
        </div>

        <hr style="border:0;border-top:1px solid var(--border);margin:18px 0;">

        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:12px;">
            <h3 style="margin:0;font-size:15.5px;">🚀 API Lokal Sendiri (FFmpeg + Suara TTS — Fallback Tanpa GPU)</h3>
            <span class="badge <?= $ffmpegReady ? 'badge-green' : 'badge-amber' ?>">
                <?= $ffmpegReady ? '✓ API Lokal Siap Pakai (Rp 0)' : '⚠ FFmpeg Belum Terdeteksi' ?>
            </span>
        </div>

        <div class="grid grid-2" style="margin-bottom:14px;">
            <div>
                <label class="field-label">API Key Lokal Anda (Bearer Token untuk Aplikasi Luar)</label>
                <input type="text" readonly value="<?= Helpers::e($localApiKey ?? '') ?>" onclick="this.select()" style="font-family:monospace;background:var(--bg-soft);">
                <div style="font-size:11.5px;color:var(--muted);margin-top:4px;">
                    Endpoint Video: <code>POST <?= Helpers::e(($appBaseUrl ?? '') . '/api/v1/render-video') ?></code><br>
                    Endpoint TTS: <code>POST <?= Helpers::e(($appBaseUrl ?? '') . '/api/v1/tts') ?></code> • Health: <code>GET /api/v1/health</code>
                </div>
            </div>
            <div>
                <label class="field-label">Harga Jual Render API Lokal per Video (Rp — 0 = Gratis)</label>
                <input type="number" name="local_render_cost_idr" min="0" step="100" value="<?= Helpers::e($settings['local_render_cost_idr'] ?? '0') ?>">
                <div style="font-size:11.5px;color:var(--muted);margin-top:4px;">
                    Biarkan <strong>0</strong> agar gratis, atau isi nominal Rupiah jika ingin dijual sebagai kredit SaaS.
                </div>
            </div>
        </div>

        <hr style="border:0;border-top:1px solid var(--border);margin:18px 0;">

        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:12px;">
            <h3 style="margin:0;font-size:15.5px;">🔐 Login Google OAuth 2.0 (Tanpa Password)</h3>
            <span class="badge <?= ! empty($googleConfigured) ? 'badge-green' : 'badge-amber' ?>">
                <?= ! empty($googleConfigured) ? '✓ Login Google Aktif' : '⚠ Belum Diisi — Isi Client ID & Secret' ?>
            </span>
        </div>

        <div class="grid grid-2" style="margin-bottom:14px;">
            <div>
                <label class="field-label">Google Client ID</label>
                <input type="text" name="google_client_id" value="<?= Helpers::e($settings['google_client_id'] ?? '') ?>" placeholder="xxxxxxxxxxxx.apps.googleusercontent.com">
            </div>
            <div>
                <label class="field-label">Google Client Secret</label>
                <input type="password" name="google_client_secret" value="<?= Helpers::e($settings['google_client_secret'] ?? '') ?>" placeholder="GOCSPX-...">
            </div>
        </div>

        <div class="grid grid-2" style="margin-bottom:14px;">
            <div>
                <label class="field-label">Authorized Redirect URI (Opsional — otomatis jika kosong)</label>
                <input type="text" name="google_redirect_uri" value="<?= Helpers::e($settings['google_redirect_uri'] ?? '') ?>" placeholder="<?= Helpers::e($googleRedirectUri ?? '') ?>">
                <div style="font-size:11.5px;color:var(--muted);margin-top:4px;">
                    Salin ke Google Cloud Console → Authorized redirect URIs: <code><?= Helpers::e($googleRedirectUri ?? '') ?></code>
                </div>
            </div>
            <div>
                <label class="field-label">Email Google Admin (Agar Admin Juga Bisa Masuk via Google)</label>
                <input type="email" name="admin_google_email" value="<?= Helpers::e($settings['admin_google_email'] ?? '') ?>" placeholder="emailanda@gmail.com">
                <div style="font-size:11.5px;color:var(--muted);margin-top:4px;">
                    Email Google ini otomatis mendapat hak akses Panel Admin saat login.
                </div>
            </div>
        </div>

        <hr style="border:0;border-top:1px solid var(--border);margin:18px 0;">

        <div class="grid grid-3" style="margin-bottom:14px;">
            <div>
                <label class="field-label">Mode Pembayaran Pembeli</label>
                <select name="payment_gateway">
                    <option value="manual" <?= ($settings['payment_gateway'] ?? 'manual') === 'manual' ? 'selected' : '' ?>>Manual QRIS / OVO / Transfer BCA (Langsung Jalan)</option>
                    <option value="tripay" <?= ($settings['payment_gateway'] ?? '') === 'tripay' ? 'selected' : '' ?>>Tripay Otomatis (QRIS, OVO, DANA, VA)</option>
                    <option value="midtrans" <?= ($settings['payment_gateway'] ?? '') === 'midtrans' ? 'selected' : '' ?>>Midtrans Snap Otomatis (QRIS, GoPay, VA)</option>
                </select>
            </div>
            <div>
                <label class="field-label">Bank &amp; No. Rekening Manual</label>
                <input type="text" name="manual_bank_account" value="<?= Helpers::e($settings['manual_bank_account'] ?? '') ?>" placeholder="BCA 1234567890">
            </div>
            <div>
                <label class="field-label">Atas Nama &amp; Nomor OVO Manual</label>
                <input type="text" name="manual_ovo_number" value="<?= Helpers::e($settings['manual_ovo_number'] ?? '') ?>" placeholder="0812-xxxx-xxxx">
            </div>
        </div>

        <div class="grid grid-3" style="margin-bottom:14px;">
            <div>
                <label class="field-label">Tripay API Key / Private Key / Merchant Code</label>
                <input type="text" name="tripay_api_key" value="<?= Helpers::e($settings['tripay_api_key'] ?? '') ?>" placeholder="Tripay API Key">
                <input type="password" name="tripay_private_key" value="<?= Helpers::e($settings['tripay_private_key'] ?? '') ?>" placeholder="Tripay Private Key" style="margin-top:6px;">
                <input type="text" name="tripay_merchant_code" value="<?= Helpers::e($settings['tripay_merchant_code'] ?? '') ?>" placeholder="Merchant Code (mis: T12345)" style="margin-top:6px;">
            </div>
            <div>
                <label class="field-label">Midtrans Server Key &amp; Mode</label>
                <input type="password" name="midtrans_server_key" value="<?= Helpers::e($settings['midtrans_server_key'] ?? '') ?>" placeholder="SB-Mid-server-... / Mid-server-...">
                <select name="midtrans_mode" style="margin-top:6px;">
                    <option value="sandbox" <?= ($settings['midtrans_mode'] ?? 'sandbox') === 'sandbox' ? 'selected' : '' ?>>Sandbox (Uji Coba)</option>
                    <option value="production" <?= ($settings['midtrans_mode'] ?? '') === 'production' ? 'selected' : '' ?>>Production (Live)</option>
                </select>
            </div>
            <div>
                <label class="field-label">Upload Gambar QRIS Statis (Opsional)</label>
                <input type="file" name="manual_qris_file" accept="image/*" style="padding:7px;">
                <?php if (! empty($settings['manual_qris_image'])): ?>
                    <div style="margin-top:6px;font-size:11.5px;color:var(--emerald);">✓ QRIS aktif: <?= Helpers::e($settings['manual_qris_image']) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <button type="submit" class="btn btn-primary">💾 Simpan Semua Pengaturan</button>
    </form>

    <!-- User Management -->
    <div class="card">
        <h2 style="margin:0 0 12px;font-size:18px;">👥 Kelola Pengguna &amp; Saldo Kredit</h2>
        <div style="overflow-x:auto;">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nama</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Saldo Kredit</th>
                        <th>Tambah Kredit Manual</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($usersList as $u): ?>
                        <tr>
                            <td>#<?= (int) $u['id'] ?></td>
                            <td><strong><?= Helpers::e((string) $u['name']) ?></strong></td>
                            <td><?= Helpers::e((string) $u['email']) ?></td>
                            <td><span class="badge"><?= Helpers::e(strtoupper((string) $u['role'])) ?></span></td>
                            <td style="color:var(--emerald);font-weight:800;"><?= Helpers::formatRp((int) $u['credits_idr']) ?></td>
                            <td>
                                <form method="POST" action="/admin/user-credit" style="display:flex;gap:6px;align-items:center;">
                                    <input type="hidden" name="_token" value="<?= Helpers::e(Helpers::csrfToken()) ?>">
                                    <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                    <input type="number" name="add_credits" value="50000" step="5000" style="width:120px;padding:6px 8px;">
                                    <button type="submit" class="btn btn-secondary btn-sm">+ Tambah</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>
