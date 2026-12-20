<?php
declare(strict_types=1);

namespace App\Payment;

use App\Database;
use App\OrderService;

/**
 * Menghubungkan pesanan dengan payment gateway: membuat transaksi,
 * menerima webhook, dan sinkronisasi status (fallback jika webhook terlambat).
 */
final class PaymentManager
{
    private GatewayInterface $gateway;

    public function __construct(?GatewayInterface $gateway = null)
    {
        $this->gateway = $gateway ?? self::makeGateway();
    }

    public static function makeGateway(?string $driver = null): GatewayInterface
    {
        $driver ??= (string) config('payment.driver', 'simulator');
        return match ($driver) {
            'midtrans' => new MidtransGateway(
                (string) config('payment.midtrans.server_key', ''),
                (string) config('payment.midtrans.client_key', ''),
                (bool) config('payment.midtrans.is_production', false),
                (string) config('payment.midtrans.qris_acquirer', 'gopay'),
            ),
            'simulator' => new SimulatorGateway(),
            default => throw new PaymentException("Driver pembayaran '$driver' tidak dikenal."),
        };
    }

    public function gateway(): GatewayInterface
    {
        return $this->gateway;
    }

    public static function latest(int $orderId): ?array
    {
        return Database::one('SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1', [$orderId]);
    }

    /** Buat percobaan pembayaran baru untuk pesanan (pertama kali atau saat QR kedaluwarsa). */
    public function create(array $order): array
    {
        if ($order['status'] !== 'pending_payment') {
            throw new PaymentException('Pesanan ini tidak menunggu pembayaran.');
        }
        $remaining = (int) floor((strtotime((string) $order['expires_at']) - time()) / 60);
        if ($remaining < 1) {
            throw new PaymentException('Batas waktu pembayaran pesanan sudah habis.');
        }

        $attempt = (int) Database::value('SELECT COUNT(*) FROM payments WHERE order_id = ?', [$order['id']]);
        $reference = $attempt === 0 ? $order['order_number'] : $order['order_number'] . '-' . ($attempt + 1);
        $items = OrderService::items((int) $order['id']);

        if ($order['payment_method'] === 'qris') {
            $expiry = max(1, min((int) config('order.qris_expiry_minutes', 15), $remaining));
            $r = $this->gateway->createQris($order, $items, $reference, $expiry);
            $id = Database::insert(
                'INSERT INTO payments (order_id, gateway, method, reference, transaction_id, amount, qr_string, qr_url, expires_at, raw_response)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$order['id'], $this->gateway->name(), 'qris', $reference, $r['transaction_id'], $order['total'], $r['qr_string'], $r['qr_url'], $r['expires_at'], json_encode($r['raw'])]
            );
        } elseif ($order['payment_method'] === 'gateway') {
            $r = $this->gateway->createCheckout($order, $items, $reference, $remaining);
            $id = Database::insert(
                'INSERT INTO payments (order_id, gateway, method, reference, amount, snap_token, redirect_url, expires_at, raw_response)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$order['id'], $this->gateway->name(), 'checkout', $reference, $order['total'], $r['token'], $r['redirect_url'], $r['expires_at'], json_encode($r['raw'])]
            );
        } else {
            throw new PaymentException('Metode ini tidak memerlukan pembayaran online.');
        }
        return Database::one('SELECT * FROM payments WHERE id = ?', [$id]);
    }

    /**
     * Cek status langsung ke gateway (dipakai polling halaman bayar & sebelum kedaluwarsa).
     * Dibatasi maksimal sekali per 5 detik per transaksi kecuali $force.
     */
    public function sync(array $payment, bool $force = false): array
    {
        if ($payment['status'] !== 'pending') {
            return $payment;
        }
        if (!$force && $payment['last_checked_at'] && time() - strtotime($payment['last_checked_at']) < 5) {
            return $payment;
        }
        Database::exec('UPDATE payments SET last_checked_at = NOW() WHERE id = ?', [$payment['id']]);
        $result = $this->gateway->status($payment['reference']);
        return $this->apply($payment, $result['status'], $result['transaction_id'], $result['amount'], $result['raw']);
    }

    /** Terapkan status dari gateway ke payment & order. Idempotent. */
    public function apply(array $payment, string $status, ?string $transactionId, ?int $amount, array $raw): array
    {
        if ($status === 'pending' || $status === $payment['status']) {
            return $payment;
        }
        if ($status === 'paid' && $amount !== null && $amount !== (int) $payment['amount']) {
            $this->log($payment['reference'], 'amount_mismatch', true, ['expected' => $payment['amount'], 'got' => $amount, 'raw' => $raw]);
            return $payment;
        }

        Database::transaction(function () use ($payment, $status, $transactionId, $raw) {
            $locked = Database::one('SELECT * FROM payments WHERE id = ? FOR UPDATE', [$payment['id']]);
            // Status final tidak boleh mundur (mis. notifikasi "expire" telat setelah "settlement").
            if ($locked['status'] === 'paid' && $status !== 'refunded') {
                return;
            }
            Database::exec(
                'UPDATE payments SET status = ?, transaction_id = COALESCE(?, transaction_id), raw_response = ?,
                        paid_at = IF(? = "paid", NOW(), paid_at) WHERE id = ?',
                [$status, $transactionId, json_encode($raw), $status, $payment['id']]
            );
            if ($status === 'paid') {
                OrderService::markPaid((int) $payment['order_id']);
            } elseif ($status === 'refunded') {
                Database::exec("UPDATE orders SET payment_status = 'refunded' WHERE id = ?", [$payment['order_id']]);
            }
            // failed / expired: hanya percobaan ini yang gagal. Pesanan tetap bisa dibayar ulang
            // sampai orders.expires_at lewat (lihat OrderService::expireStale).
        });

        return Database::one('SELECT * FROM payments WHERE id = ?', [$payment['id']]);
    }

    /** Proses webhook. Mengembalikan [httpStatus, body]. */
    public function handleNotification(string $body, array $headers): array
    {
        $n = $this->gateway->parseNotification($body, $headers);
        $this->log($n['reference'], 'notification:' . $n['status'], $n['valid'], $n['raw']);

        if (!$n['valid']) {
            return [403, ['ok' => false, 'message' => 'invalid signature']];
        }
        $payment = $n['reference'] ? Database::one('SELECT * FROM payments WHERE reference = ?', [$n['reference']]) : null;
        if (!$payment) {
            // 200 supaya gateway tidak mengulang notifikasi untuk transaksi yang bukan milik kita (mis. tes dashboard).
            return [200, ['ok' => true, 'message' => 'unknown reference, ignored']];
        }

        $status = $n['status'];
        $txId = $n['transaction_id'];
        $amount = $n['amount'];
        $raw = $n['raw'];
        // Lapisan pengaman kedua: konfirmasi ulang ke API gateway sebelum menandai lunas.
        if ($status === 'paid' && $this->gateway instanceof MidtransGateway) {
            try {
                $confirm = $this->gateway->status($n['reference']);
                $status = $confirm['status'];
                $txId = $confirm['transaction_id'] ?? $txId;
                $amount = $confirm['amount'] ?? $amount;
                $raw = $confirm['raw'];
            } catch (\Throwable $e) {
                // Signature sudah valid; tetap proses dengan data notifikasi.
                error_log('[ewarung] konfirmasi status gagal: ' . $e->getMessage());
            }
        }
        $this->apply($payment, $status, $txId, $amount, $raw);
        return [200, ['ok' => true]];
    }

    public function log(?string $reference, string $event, bool $valid, array $payload): void
    {
        try {
            Database::exec(
                'INSERT INTO payment_logs (gateway, reference, event, signature_valid, payload) VALUES (?, ?, ?, ?, ?)',
                [$this->gateway->name(), $reference, mb_substr($event, 0, 40), $valid ? 1 : 0, json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]
            );
        } catch (\Throwable $e) {
            error_log('[ewarung] gagal menulis payment_logs: ' . $e->getMessage());
        }
    }
}
