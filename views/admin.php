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
/** @var string $adminError */
/** @var bool $usingDefaultPass */
/** @var int $unreadSecurityAlerts */
/** @var array $securityEvents */
/** @var array $blockedIps */
/** @var string $currentIp */

use AmbonAI\Helpers;
?>
<section class="container" style="padding:26px 20px;">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:18px;">
        <div>
            <span class="badge badge-rose">👑 Panel Admin SaaS</span>
            <h1 style="margin:6px 0 0;font-size:26px;">Kontrol Penuh Ambon Creative</h1>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
            <a href="#keamanan" class="badge <?= ($unreadSecurityAlerts ?? 0) > 0 ? 'badge-rose' : 'badge-green' ?>" style="text-decoration:none;">
                <?= ($unreadSecurityAlerts ?? 0) > 0
                    ? '🚨 ' . (int) $unreadSecurityAlerts . ' Peringatan Penyusup Baru!'
                    : '🛡️ Keamanan Aktif • IP Anda: ' . Helpers::e($currentIp ?? '') ?>
            </a>
            <span class="badge <?= $ffmpegReady ? 'badge-green' : 'badge-amber' ?>">
                <?= $ffmpegReady ? '✓ FFmpeg Server Aktif' : '⚠ FFmpeg Belum Terpasang' ?>
            </span>
        </div>
    </div>

    <?php if (! empty($usingDefaultPass)): ?>
        <div class="alert alert-err" style="border:2px solid #dc2626;background:#fef2f2;color:#991b1b;margin-bottom:14px;">
            <strong>🚨 BAHAYA TINGGI — PASSWORD BAWAAN MASIH AKTIF!</strong><br>
            Akun Admin Anda masih memakai password default. Segera ganti dengan password kuat minimal 12 karakter di bagian <a href="#keamanan" style="color:#991b1b;font-weight:800;text-decoration:underline;">🛡️ Pusat Keamanan di bawah ini</a> sekarang juga!
        </div>
    <?php endif; ?>

    <?php if (($unreadSecurityAlerts ?? 0) > 0): ?>
        <div class="alert alert-err" style="border:2px solid #ea580c;background:#fff7ed;color:#9a3412;margin-bottom:14px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
            <div>
                <strong>🚨 DETEKSI AKSES ILEGAL:</strong> Terdapat <strong><?= (int) $unreadSecurityAlerts ?></strong> percobaan masuk mencurigakan / ilegal yang belum dibaca. Periksa daftar IP di bagian <a href="#keamanan" style="color:#9a3412;font-weight:800;text-decoration:underline;">Log Deteksi Penyusup</a>.
            </div>
            <form method="POST" action="/admin/security/mark-read" style="margin:0;">
                <input type="hidden" name="_token" value="<?= Helpers::e(Helpers::csrfToken()) ?>">
                <button type="submit" class="btn btn-secondary btn-sm">✓ Tandai Sudah Dibaca</button>
            </form>
        </div>
    <?php endif; ?>

    <?php if ($flash !== ''): ?>
        <div class="alert alert-ok"><?= Helpers::e($flash) ?></div>
    <?php endif; ?>
    <?php if (! empty($adminError)): ?>
        <div class="alert alert-err"><?= Helpers::e($adminError) ?></div>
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
            <div style="font-size:12px;color:var(--muted);">Alert Keamanan / IP Blokir</div>
            <div style="font-size:24px;font-weight:900;margin-top:4px;color:<?= ($unreadSecurityAlerts ?? 0) > 0 ? '#dc2626' : 'var(--emerald)' ?>;">
                <?= (int) ($unreadSecurityAlerts ?? 0) ?> <span style="font-size:13px;color:var(--muted);">/ <?= count($blockedIps ?? []) ?> IP</span>
            </div>
        </div>
    </div>

    <!-- Security Center: Change Admin Password + Intrusion Notifications + Audit Log -->
    <div id="keamanan" class="card" style="margin-bottom:22px;border:1.5px solid rgba(220,38,38,.35);">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:16px;">
            <div>
                <h2 style="margin:0;font-size:19px;">🛡️ Pusat Keamanan, Ganti Password Admin &amp; Notifikasi Akses Ilegal</h2>
                <div style="font-size:12.5px;color:var(--muted);margin-top:3px;">
                    Proteksi aktif: Auto-Lockout Brute-Force, Deteksi SQLi/XSS/Scanner, Anti-Hijack Sesi, Anti-PHP Upload, &amp; Alert Real-Time.
                </div>
            </div>
            <form method="POST" action="/admin/security/logout-all" style="margin:0;" onsubmit="return confirm('Keluarkan paksa semua perangkat lain yang login ke akun Admin?');">
                <input type="hidden" name="_token" value="<?= Helpers::e(Helpers::csrfToken()) ?>">
                <button type="submit" class="btn btn-secondary btn-sm">🔒 Keluarkan Semua Perangkat Lain</button>
            </form>
        </div>

        <div class="grid grid-2" style="gap:18px;margin-bottom:18px;">
            <!-- 1. Change Admin Password & Email -->
            <form method="POST" action="/admin/security/password" style="background:var(--bg-soft);padding:16px;border-radius:12px;border:1px solid var(--border);">
                <input type="hidden" name="_token" value="<?= Helpers::e(Helpers::csrfToken()) ?>">
                <h3 style="margin:0 0 10px;font-size:15px;">🔐 Ganti Password &amp; Email Login Admin</h3>
                <div style="margin-bottom:10px;">
                    <label class="field-label">Email Login Admin</label>
                    <input type="email" name="new_email" required value="<?= Helpers::e((string) ($user['email'] ?? '')) ?>">
                </div>
                <div style="margin-bottom:10px;">
                    <label class="field-label">Password Admin Saat Ini</label>
                    <input type="password" name="current_password" required placeholder="Masukkan password lama">
                </div>
                <div style="margin-bottom:10px;">
                    <label class="field-label" style="display:flex;justify-content:space-between;align-items:center;">
                        <span>Password Baru (Min. 12 Karakter: Huruf Besar, Kecil, Angka &amp; Simbol)</span>
                        <button type="button" id="btnGenStrongPass" class="btn btn-secondary btn-sm" style="padding:2px 8px;font-size:11px;">⚡ Buat Acak Kuat</button>
                    </label>
                    <input type="text" id="newAdminPass" name="new_password" required minlength="12" autocomplete="new-password" placeholder="Contoh: Ambon#Studio2026!Kuat">
                </div>
                <div style="margin-bottom:12px;">
                    <label class="field-label">Ulangi Password Baru</label>
                    <input type="text" id="confirmAdminPass" name="confirm_password" required minlength="12" autocomplete="new-password" placeholder="Ketik ulang password baru">
                </div>
                <button type="submit" class="btn btn-primary btn-sm" style="width:100%;">🔐 Simpan Password Baru &amp; Putus Sesi Lain</button>
            </form>

            <!-- 2. Real-Time Intrusion Alert Channels -->
            <div style="background:var(--bg-soft);padding:16px;border-radius:12px;border:1px solid var(--border);">
                <form method="POST" action="/admin/security/settings">
                    <input type="hidden" name="_token" value="<?= Helpers::e(Helpers::csrfToken()) ?>">
                    <h3 style="margin:0 0 10px;font-size:15px;">🚨 Notifikasi Real-Time Jika Ada Akun Masuk Ilegal</h3>
                    <div style="margin-bottom:10px;">
                        <label class="field-label">Email Penerima Peringatan Keamanan</label>
                        <input type="email" name="security_alert_email" value="<?= Helpers::e($settings['security_alert_email'] ?? '') ?>" placeholder="emailpribadi@gmail.com">
                    </div>
                    <div class="grid grid-2" style="gap:8px;margin-bottom:10px;">
                        <div>
                            <label class="field-label">Telegram Bot Token (Notif Instan ke HP)</label>
                            <input type="password" name="security_telegram_bot_token" value="<?= Helpers::e($settings['security_telegram_bot_token'] ?? '') ?>" placeholder="123456:ABC-DEF...">
                        </div>
                        <div>
                            <label class="field-label">Telegram Chat ID Anda</label>
                            <input type="text" name="security_telegram_chat_id" value="<?= Helpers::e($settings['security_telegram_chat_id'] ?? '') ?>" placeholder="mis: 987654321">
                        </div>
                    </div>
                    <div style="margin-bottom:10px;">
                        <label class="field-label">Webhook URL Opsional (WA Gateway / Discord / Slack)</label>
                        <input type="text" name="security_webhook_url" value="<?= Helpers::e($settings['security_webhook_url'] ?? '') ?>" placeholder="https://discord.com/api/webhooks/... atau API WA">
                    </div>
                    <div class="grid grid-2" style="gap:8px;margin-bottom:10px;">
                        <div>
                            <label class="field-label">Batas Gagal Login (Auto-Blokir IP)</label>
                            <input type="number" name="security_max_attempts" min="3" max="20" value="<?= Helpers::e($settings['security_max_attempts'] ?? '5') ?>">
                        </div>
                        <div>
                            <label class="field-label">Durasi Kunci IP (Menit)</label>
                            <input type="number" name="security_lockout_minutes" min="5" max="1440" value="<?= Helpers::e($settings['security_lockout_minutes'] ?? '15') ?>">
                        </div>
                    </div>
                    <label style="display:flex;align-items:center;gap:8px;font-size:12.5px;margin-bottom:12px;cursor:pointer;">
                        <input type="checkbox" name="security_alert_on_new_ip" value="1" <?= ($settings['security_alert_on_new_ip'] ?? '1') === '1' ? 'checked' : '' ?> style="width:auto;">
                        <span>Kirim notifikasi segera jika akun Admin login dari IP baru</span>
                    </label>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;">
                        <button type="submit" class="btn btn-primary btn-sm" style="flex:1;">💾 Simpan Proteksi</button>
                    </div>
                </form>
                <form method="POST" action="/admin/security/test-alert" style="margin-top:8px;">
                    <input type="hidden" name="_token" value="<?= Helpers::e(Helpers::csrfToken()) ?>">
                    <button type="submit" class="btn btn-secondary btn-sm" style="width:100%;">🧪 Kirim Tes Notifikasi ke Email / Telegram / Webhook</button>
                </form>
            </div>
        </div>

        <!-- 3. Intrusion Audit Table -->
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin:12px 0 8px;">
            <h3 style="margin:0;font-size:15px;">📋 Log Deteksi Akses Ilegal &amp; Aktivitas Mencurigakan</h3>
            <?php if (($unreadSecurityAlerts ?? 0) > 0): ?>
                <form method="POST" action="/admin/security/mark-read" style="margin:0;">
                    <input type="hidden" name="_token" value="<?= Helpers::e(Helpers::csrfToken()) ?>">
                    <button type="submit" class="btn btn-secondary btn-sm">✓ Tandai Semua Dibaca</button>
                </form>
            <?php endif; ?>
        </div>
        <div style="overflow-x:auto;margin-bottom:14px;">
            <table>
                <thead>
                    <tr>
                        <th>Waktu (WIT)</th>
                        <th>Level</th>
                        <th>Kejadian</th>
                        <th>Target / Akun</th>
                        <th>IP Penyerang</th>
                        <th>Detail</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($securityEvents)): ?>
                        <tr><td colspan="7" style="color:var(--muted);">Belum ada aktivitas mencurigakan — website aman terkendali.</td></tr>
                    <?php else: ?>
                        <?php foreach ($securityEvents as $ev):
                            $sev = (string) ($ev['severity'] ?? 'info');
                            $sevStyle = $sev === 'critical'
                                ? 'background:#dc2626;color:#fff;'
                                : ($sev === 'high' ? 'background:#ea580c;color:#fff;' : ($sev === 'medium' ? 'background:#d97706;color:#fff;' : 'background:#0f766e;color:#fff;'));
                            $witStr = gmdate('d/m H:i:s', strtotime((string) $ev['created_at'] . ' UTC') + 9 * 3600);
                            $evIp = (string) ($ev['ip_address'] ?? '');
                        ?>
                            <tr style="<?= empty($ev['is_read']) && $sev !== 'info' ? 'background:rgba(220,38,38,.06);' : '' ?>">
                                <td style="white-space:nowrap;font-size:12px;"><?= Helpers::e($witStr) ?></td>
                                <td><span class="badge" style="<?= $sevStyle ?>font-size:10.5px;"><?= Helpers::e(strtoupper($sev)) ?></span></td>
                                <td style="font-size:12px;font-weight:700;"><?= Helpers::e((string) $ev['event_type']) ?></td>
                                <td style="font-size:12px;"><?= Helpers::e((string) $ev['target_identity']) ?></td>
                                <td style="font-family:monospace;font-size:12px;"><?= Helpers::e($evIp) ?></td>
                                <td style="font-size:12px;max-width:340px;">
                                    <?= Helpers::e((string) $ev['details']) ?>
                                    <?php if (! empty($ev['notified_external'])): ?>
                                        <span style="color:var(--emerald);font-weight:700;"> [Notif Terkirim]</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($evIp !== '' && $evIp !== ($currentIp ?? '') && $sev !== 'info'): ?>
                                        <form method="POST" action="/admin/security/block-ip" style="margin:0;">
                                            <input type="hidden" name="_token" value="<?= Helpers::e(Helpers::csrfToken()) ?>">
                                            <input type="hidden" name="ip_address" value="<?= Helpers::e($evIp) ?>">
                                            <input type="hidden" name="reason" value="<?= Helpers::e('Diblokir dari event ' . $ev['event_type']) ?>">
                                            <button type="submit" class="btn btn-secondary btn-sm" style="color:#dc2626;border-color:#fca5a5;">🚫 Blokir IP</button>
                                        </form>
                                    <?php else: ?>
                                        <span style="font-size:11px;color:var(--muted);">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if (! empty($blockedIps)): ?>
            <h3 style="margin:12px 0 8px;font-size:14.5px;">🚫 Daftar IP Terblokir (<?= count($blockedIps) ?>)</h3>
            <div style="overflow-x:auto;">
                <table>
                    <thead>
                        <tr>
                            <th>IP Address</th>
                            <th>Alasan</th>
                            <th>Berakhir</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($blockedIps as $bip): ?>
                            <tr>
                                <td style="font-family:monospace;font-weight:700;"><?= Helpers::e((string) $bip['ip_address']) ?></td>
                                <td style="font-size:12.5px;"><?= Helpers::e((string) $bip['reason']) ?></td>
                                <td style="font-size:12px;"><?= ! empty($bip['expires_at']) ? Helpers::e((string) $bip['expires_at']) . ' UTC' : 'Permanen' ?></td>
                                <td>
                                    <form method="POST" action="/admin/security/unblock-ip" style="margin:0;">
                                        <input type="hidden" name="_token" value="<?= Helpers::e(Helpers::csrfToken()) ?>">
                                        <input type="hidden" name="ip_address" value="<?= Helpers::e((string) $bip['ip_address']) ?>">
                                        <button type="submit" class="btn btn-secondary btn-sm">✓ Buka Blokir</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <script>
    (function () {
        var btn = document.getElementById('btnGenStrongPass');
        if (!btn) return;
        btn.addEventListener('click', function () {
            var upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
            var lower = 'abcdefghijkmnopqrstuvwxyz';
            var nums = '23456789';
            var syms = '!@#$%&*?';
            var all = upper + lower + nums + syms;
            var arr = new Uint32Array(18);
            window.crypto.getRandomValues(arr);
            var chars = [
                upper[arr[0] % upper.length],
                lower[arr[1] % lower.length],
                nums[arr[2] % nums.length],
                syms[arr[3] % syms.length]
            ];
            for (var i = 4; i < 16; i++) {
                chars.push(all[arr[i] % all.length]);
            }
            for (var j = chars.length - 1; j > 0; j--) {
                var k = arr[j] % (j + 1);
                var t = chars[j]; chars[j] = chars[k]; chars[k] = t;
            }
            var pw = chars.join('');
            document.getElementById('newAdminPass').value = pw;
            document.getElementById('confirmAdminPass').value = pw;
        });
    })();
    </script>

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

        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:12px;">
            <h3 style="margin:0;font-size:15.5px;">✨ ElevenLabs Audio AI (Khusus Suara Ultra-Realistis &amp; Instant Voice Cloning)</h3>
            <span class="badge <?= ! empty($elevenConfigured) ? 'badge-green' : 'badge-amber' ?>">
                <?= ! empty($elevenConfigured) ? '✓ ElevenLabs Aktif' : '⚠ Belum Diisi — Isi API Key ElevenLabs' ?>
            </span>
        </div>

        <div class="grid grid-3" style="margin-bottom:14px;">
            <div>
                <label class="field-label">API Key ElevenLabs (xi-api-key)</label>
                <input type="password" name="elevenlabs_api_key" value="<?= Helpers::e($settings['elevenlabs_api_key'] ?? '') ?>" placeholder="sk_...">
                <div style="font-size:11px;color:var(--muted);margin-top:4px;">
                    Ambil di <strong>elevenlabs.io → Profile → API Keys</strong>. Otomatis mengaktifkan suara Pro &amp; Instant Voice Clone!
                </div>
            </div>
            <div>
                <label class="field-label">Model Audio ElevenLabs</label>
                <?php $elMod = $settings['elevenlabs_model_id'] ?? 'eleven_multilingual_v2'; ?>
                <select name="elevenlabs_model_id">
                    <option value="eleven_multilingual_v2" <?= $elMod === 'eleven_multilingual_v2' ? 'selected' : '' ?>>Eleven Multilingual v2 (Terbaik Bahasa Indonesia)</option>
                    <option value="eleven_flash_v2_5" <?= $elMod === 'eleven_flash_v2_5' ? 'selected' : '' ?>>Eleven Flash v2.5 (Sangat Cepat &amp; Hemat Kredit)</option>
                    <option value="eleven_turbo_v2_5" <?= $elMod === 'eleven_turbo_v2_5' ? 'selected' : '' ?>>Eleven Turbo v2.5 (Cepat + Kualitas Tinggi)</option>
                </select>
            </div>
            <div>
                <label class="field-label">Default Voice ID ElevenLabs (Opsional)</label>
                <input type="text" name="elevenlabs_default_voice_id" value="<?= Helpers::e($settings['elevenlabs_default_voice_id'] ?? '') ?>" placeholder="mis: 21m00Tcm4TlvDq8ikWAM atau ID suara Anda">
                <div style="font-size:11px;color:var(--muted);margin-top:4px;">
                    Kosongkan untuk pakai daftar suara bawaan &amp; suara akun ElevenLabs Anda otomatis.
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
