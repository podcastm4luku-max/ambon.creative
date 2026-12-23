<?php

declare(strict_types=1);

namespace AmbonAI\Services;

use AmbonAI\Database;
use AmbonAI\Helpers;

class PaymentService
{
    public static function createOrder(array $user, int $packageId, string $method = 'qris'): array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT * FROM packages WHERE id = ? AND is_active = 1');
        $stmt->execute([$packageId]);
        $pkg = $stmt->fetch();

        if (! $pkg) {
            return ['ok' => false, 'message' => 'Paket kredit tidak ditemukan.'];
        }

        $method = in_array($method, ['qris', 'ovo', 'bca_va', 'bank_transfer'], true) ? $method : 'qris';
        $gateway = Helpers::setting('payment_gateway', 'manual');
        $orderCode = 'AMB-' . date('ymd') . '-' . strtoupper(Helpers::randomHex(3));
        $baseAmount = (int) $pkg['price_idr'];
        $creditsIdr = (int) $pkg['credits_idr'];
        $amountToPay = $baseAmount;
        $checkoutUrl = null;
        $externalRef = null;

        if ($gateway === 'tripay') {
            $tp = self::createTripayInvoice($orderCode, $user, $pkg, $method);
            if ($tp['ok']) {
                $checkoutUrl = $tp['checkout_url'];
                $externalRef = $tp['reference'];
            } else {
                return $tp;
            }
        } elseif ($gateway === 'midtrans') {
            $mt = self::createMidtransSnap($orderCode, $user, $pkg);
            if ($mt['ok']) {
                $checkoutUrl = $mt['redirect_url'];
                $externalRef = $orderCode;
            } else {
                return $mt;
            }
        } else {
            // Manual QRIS / OVO / Bank transfer with unique 3-digit verification code
            $uniqueCode = random_int(111, 989);
            $amountToPay = $baseAmount + $uniqueCode;
        }

        $now = gmdate('Y-m-d H:i:s');
        $pdo->prepare('INSERT INTO transactions (order_code, user_id, package_id, package_name, amount_idr, credits_idr, payment_method, gateway, status, checkout_url, external_ref, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([
                $orderCode,
                (int) $user['id'],
                (int) $pkg['id'],
                (string) $pkg['name'],
                $amountToPay,
                $creditsIdr,
                $method,
                $gateway,
                'pending',
                $checkoutUrl,
                $externalRef,
                $now,
            ]);

        return [
            'ok' => true,
            'order_code' => $orderCode,
            'amount_idr' => $amountToPay,
            'credits_idr' => $creditsIdr,
            'gateway' => $gateway,
            'payment_method' => $method,
            'checkout_url' => $checkoutUrl,
        ];
    }

    public static function markOrderPaid(string $orderCode, ?string $externalRef = null): bool
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT * FROM transactions WHERE order_code = ?');
            $stmt->execute([$orderCode]);
            $tx = $stmt->fetch();

            if (! $tx || $tx['status'] === 'paid') {
                $pdo->rollBack();

                return false;
            }

            $now = gmdate('Y-m-d H:i:s');
            $pdo->prepare('UPDATE transactions SET status = ?, paid_at = ?, external_ref = COALESCE(?, external_ref) WHERE id = ?')
                ->execute(['paid', $now, $externalRef, (int) $tx['id']]);

            $pdo->prepare('UPDATE users SET credits_idr = credits_idr + ? WHERE id = ?')
                ->execute([(int) $tx['credits_idr'], (int) $tx['user_id']]);

            $pdo->commit();

            return true;
        } catch (\Throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            return false;
        }
    }

    public static function handleTripayWebhook(string $rawBody, string $headerSig): array
    {
        $privateKey = trim(Helpers::setting('tripay_private_key', ''));
        if ($privateKey === '') {
            return ['ok' => false, 'status' => 403, 'message' => 'Tripay private key not configured'];
        }
        $expected = hash_hmac('sha256', $rawBody, $privateKey);
        if (! hash_equals($expected, $headerSig)) {
            return ['ok' => false, 'status' => 403, 'message' => 'Invalid signature'];
        }
        $data = json_decode($rawBody, true);
        if (! is_array($data)) {
            return ['ok' => false, 'status' => 400, 'message' => 'Invalid JSON'];
        }
        $merchantRef = (string) ($data['merchant_ref'] ?? '');
        $status = strtoupper((string) ($data['status'] ?? ''));
        if ($status === 'PAID' && $merchantRef !== '') {
            self::markOrderPaid($merchantRef, (string) ($data['reference'] ?? ''));
        }

        return ['ok' => true, 'status' => 200, 'message' => 'OK'];
    }

    public static function handleMidtransWebhook(array $data): array
    {
        $serverKey = trim(Helpers::setting('midtrans_server_key', ''));
        if ($serverKey === '') {
            return ['ok' => false, 'status' => 403, 'message' => 'Midtrans server key not configured'];
        }
        $orderId = (string) ($data['order_id'] ?? '');
        $statusCode = (string) ($data['status_code'] ?? '');
        $grossAmount = (string) ($data['gross_amount'] ?? '');
        $sig = (string) ($data['signature_key'] ?? '');
        $expected = hash('sha512', $orderId . $statusCode . $grossAmount . $serverKey);

        if (! hash_equals($expected, $sig)) {
            return ['ok' => false, 'status' => 403, 'message' => 'Invalid signature'];
        }
        $txStatus = strtolower((string) ($data['transaction_status'] ?? ''));
        if (in_array($txStatus, ['settlement', 'capture'], true) && $orderId !== '') {
            self::markOrderPaid($orderId, (string) ($data['transaction_id'] ?? $orderId));
        }

        return ['ok' => true, 'status' => 200, 'message' => 'OK'];
    }

    private static function createTripayInvoice(string $orderCode, array $user, array $pkg, string $method): array
    {
        $apiKey = trim(Helpers::setting('tripay_api_key', ''));
        $privateKey = trim(Helpers::setting('tripay_private_key', ''));
        $merchantCode = trim(Helpers::setting('tripay_merchant_code', ''));
        $isProd = Helpers::setting('tripay_mode', 'sandbox') === 'production';

        if ($apiKey === '' || $privateKey === '' || $merchantCode === '') {
            return ['ok' => false, 'message' => 'Kredensial Tripay belum lengkap di Panel Admin.'];
        }

        $channel = match ($method) {
            'ovo' => 'OVO',
            'bca_va' => 'BCAVA',
            default => 'QRIS2',
        };
        $amount = (int) $pkg['price_idr'];
        $sig = hash_hmac('sha256', $merchantCode . $orderCode . $amount, $privateKey);
        $url = $isProd
            ? 'https://tripay.co.id/api/transaction/create'
            : 'https://tripay.co.id/api-sandbox/transaction/create';

        $res = Helpers::httpRequest('POST', $url, [
            'Authorization' => 'Bearer ' . $apiKey,
        ], [
            'method' => $channel,
            'merchant_ref' => $orderCode,
            'amount' => $amount,
            'customer_name' => $user['name'],
            'customer_email' => $user['email'],
            'order_items' => [[
                'sku' => $pkg['slug'],
                'name' => $pkg['name'],
                'price' => $amount,
                'quantity' => 1,
            ]],
            'callback_url' => Helpers::appBaseUrl() . '/api/webhook/tripay',
            'return_url' => Helpers::appBaseUrl() . '/topup?paid=' . rawurlencode($orderCode),
            'expired_time' => time() + (3600 * 2),
            'signature' => $sig,
        ], 25);

        if (! $res['ok'] || empty($res['json']['success'])) {
            return ['ok' => false, 'message' => 'Tripay error: ' . ($res['json']['message'] ?? mb_substr($res['body'], 0, 180))];
        }

        return [
            'ok' => true,
            'checkout_url' => (string) ($res['json']['data']['checkout_url'] ?? ''),
            'reference' => (string) ($res['json']['data']['reference'] ?? ''),
        ];
    }

    private static function createMidtransSnap(string $orderCode, array $user, array $pkg): array
    {
        $serverKey = trim(Helpers::setting('midtrans_server_key', ''));
        $isProd = Helpers::setting('midtrans_mode', 'sandbox') === 'production';

        if ($serverKey === '') {
            return ['ok' => false, 'message' => 'Midtrans Server Key belum diisi di Panel Admin.'];
        }

        $url = $isProd
            ? 'https://app.midtrans.com/snap/v1/transactions'
            : 'https://app.sandbox.midtrans.com/snap/v1/transactions';

        $res = Helpers::httpRequest('POST', $url, [
            'Authorization' => 'Basic ' . base64_encode($serverKey . ':'),
            'Accept' => 'application/json',
        ], [
            'transaction_details' => [
                'order_id' => $orderCode,
                'gross_amount' => (int) $pkg['price_idr'],
            ],
            'customer_details' => [
                'first_name' => $user['name'],
                'email' => $user['email'],
            ],
            'item_details' => [[
                'id' => $pkg['slug'],
                'price' => (int) $pkg['price_idr'],
                'quantity' => 1,
                'name' => $pkg['name'],
            ]],
        ], 25);

        if (! $res['ok'] || empty($res['json']['redirect_url'])) {
            return ['ok' => false, 'message' => 'Midtrans error: ' . mb_substr($res['body'], 0, 180)];
        }

        return [
            'ok' => true,
            'redirect_url' => (string) $res['json']['redirect_url'],
        ];
    }
}
