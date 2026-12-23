<?php
/** @var array $user */
/** @var array $packages */
/** @var array $transactions */
/** @var array $settings */
/** @var ?array $activeOrder */
/** @var string $flash */
/** @var string $error */

use AmbonAI\Helpers;

$selectedPkgId = (int) ($_GET['package'] ?? 0);
$gateway = $settings['payment_gateway'] ?? 'manual';
?>
<section class="container" style="padding:28px 20px;">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
        <div>
            <span class="badge badge-green">💳 Pembayaran Lokal Indonesia (QRIS • OVO • VA • BCA)</span>
            <h1 style="margin:8px 0 4px;font-size:26px;">Top-Up Saldo Kredit AmbonAI Creative</h1>
            <p style="margin:0;color:var(--muted);font-size:13.5px;">Saldo Anda saat ini: <strong style="color:var(--emerald);"><?= Helpers::formatRp((int) $user['credits_idr']) ?></strong></p>
        </div>
        <a href="/studio" class="btn btn-secondary">← Kembali ke Studio AI</a>
    </div>

    <?php if ($flash !== ''): ?>
        <div class="alert alert-ok"><?= Helpers::e($flash) ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="alert alert-err"><?= Helpers::e($error) ?></div>
    <?php endif; ?>

    <?php if ($activeOrder): ?>
        <div class="card" style="margin-bottom:24px;border-color:#10b981;">
            <span class="badge badge-amber">⏳ Menunggu Pembayaran • <?= Helpers::e((string) $activeOrder['order_code']) ?></span>
            <h2 style="margin:10px 0 6px;font-size:20px;">Selesaikan Pembayaran Anda</h2>
            <p style="margin:0 0 12px;color:var(--muted);">
                Paket: <strong><?= Helpers::e((string) $activeOrder['package_name']) ?></strong> → Dapat Kredit <strong style="color:var(--emerald);"><?= Helpers::formatRp((int) $activeOrder['credits_idr']) ?></strong>
            </p>
            <div style="font-size:28px;font-weight:900;color:var(--coral);margin-bottom:14px;">
                Total Transfer Persis: <?= Helpers::formatRp((int) $activeOrder['amount_idr']) ?>
            </div>

            <?php if (! empty($activeOrder['checkout_url'])): ?>
                <a href="<?= Helpers::e((string) $activeOrder['checkout_url']) ?>" target="_blank" rel="noopener" class="btn btn-primary">
                    💳 Bayar Sekarang via Gateway Otomatis →
                </a>
            <?php else: ?>
                <div class="grid grid-2" style="margin-bottom:16px;">
                    <div class="card" style="background:var(--card-2);padding:14px;">
                        <strong>Transfer Bank / OVO:</strong><br>
                        Bank: <strong><?= Helpers::e($settings['manual_bank_name'] ?? 'BCA') ?></strong><br>
                        No. Rekening: <strong><?= Helpers::e($settings['manual_bank_account'] ?? '-') ?></strong><br>
                        Atas Nama: <strong><?= Helpers::e($settings['manual_bank_holder'] ?? 'AmbonAI Creative') ?></strong><br>
                        OVO / E-Wallet: <strong><?= Helpers::e($settings['manual_ovo_number'] ?? '-') ?></strong>
                    </div>
                    <?php if (! empty($settings['manual_qris_image'])): ?>
                        <div class="card" style="background:var(--card-2);padding:14px;text-align:center;">
                            <strong>Scan QRIS (OVO / DANA / GoPay / m-Banking):</strong><br>
                            <img src="<?= Helpers::e($settings['manual_qris_image']) ?>" alt="QRIS" style="max-width:210px;border-radius:10px;margin-top:8px;">
                        </div>
                    <?php endif; ?>
                </div>

                <form method="POST" action="/topup/proof" enctype="multipart/form-data" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
                    <input type="hidden" name="_token" value="<?= Helpers::e(Helpers::csrfToken()) ?>">
                    <input type="hidden" name="order_code" value="<?= Helpers::e((string) $activeOrder['order_code']) ?>">
                    <input type="file" name="proof" accept="image/*,.pdf" required style="max-width:320px;">
                    <button type="submit" class="btn btn-emerald">📤 Kirim Bukti Transfer</button>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="/topup/create">
        <input type="hidden" name="_token" value="<?= Helpers::e(Helpers::csrfToken()) ?>">

        <label class="field-label">1. Pilih Paket Kredit</label>
        <div class="grid grid-4" style="margin-bottom:20px;">
            <?php foreach ($packages as $idx => $pkg): ?>
                <?php $checked = ($selectedPkgId === (int) $pkg['id']) || ($selectedPkgId === 0 && ! empty($pkg['is_featured'])) || ($selectedPkgId === 0 && $idx === 1); ?>
                <label class="card" style="cursor:pointer;display:block;<?= ! empty($pkg['is_featured']) ? 'border-color:#a855f7;' : '' ?>">
                    <div style="display:flex;justify-content:space-between;align-items:center;">
                        <input type="radio" name="package_id" value="<?= (int) $pkg['id'] ?>" <?= $checked ? 'checked' : '' ?> style="width:auto;">
                        <?php if (! empty($pkg['badge'])): ?>
                            <span class="badge badge-green"><?= Helpers::e((string) $pkg['badge']) ?></span>
                        <?php endif; ?>
                    </div>
                    <h3 style="margin:10px 0 4px;font-size:17px;"><?= Helpers::e((string) $pkg['name']) ?></h3>
                    <div style="font-size:24px;font-weight:900;"><?= Helpers::formatRp((int) $pkg['price_idr']) ?></div>
                    <div style="font-size:12.5px;color:var(--emerald);font-weight:700;margin-top:4px;">Dapat Kredit <?= Helpers::formatRp((int) $pkg['credits_idr']) ?></div>
                    <p style="margin:8px 0 0;font-size:12px;color:var(--muted);"><?= Helpers::e((string) $pkg['tagline']) ?></p>
                </label>
            <?php endforeach; ?>
        </div>

        <div class="card" style="display:flex;align-items:end;justify-content:space-between;flex-wrap:wrap;gap:14px;margin-bottom:28px;">
            <div style="min-width:260px;flex:1;">
                <label class="field-label">2. Pilih Metode Pembayaran (Mode Gateway: <?= Helpers::e(strtoupper($gateway)) ?>)</label>
                <select name="payment_method">
                    <option value="qris">QRIS (Bayar pakai OVO, DANA, GoPay, ShopeePay, m-Banking)</option>
                    <option value="ovo">OVO Direct</option>
                    <option value="bca_va">Virtual Account BCA</option>
                    <option value="bank_transfer">Transfer Bank Manual (BCA)</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary" style="padding:12px 26px;">
                💳 Buat Tagihan Top-Up
            </button>
        </div>
    </form>

    <div class="card">
        <h3 style="margin:0 0 12px;">Riwayat Transaksi Saya</h3>
        <div style="overflow-x:auto;">
            <table>
                <thead>
                    <tr>
                        <th>Kode Order</th>
                        <th>Paket</th>
                        <th>Nominal Bayar</th>
                        <th>Kredit</th>
                        <th>Metode</th>
                        <th>Status</th>
                        <th>Waktu</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($transactions)): ?>
                        <tr><td colspan="7" style="color:var(--muted);">Belum ada riwayat transaksi.</td></tr>
                    <?php else: ?>
                        <?php foreach ($transactions as $t): ?>
                            <tr>
                                <td><strong><?= Helpers::e((string) $t['order_code']) ?></strong></td>
                                <td><?= Helpers::e((string) $t['package_name']) ?></td>
                                <td><?= Helpers::formatRp((int) $t['amount_idr']) ?></td>
                                <td style="color:var(--emerald);font-weight:700;">+<?= Helpers::formatRp((int) $t['credits_idr']) ?></td>
                                <td><?= Helpers::e(strtoupper((string) $t['payment_method'])) ?></td>
                                <td>
                                    <span class="badge <?= $t['status'] === 'paid' ? 'badge-green' : ($t['status'] === 'rejected' ? 'badge-rose' : 'badge-amber') ?>">
                                        <?= Helpers::e(strtoupper((string) $t['status'])) ?>
                                    </span>
                                </td>
                                <td><?= Helpers::e((string) $t['created_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>
