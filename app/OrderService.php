<?php
declare(strict_types=1);

namespace App;

use App\Payment\PaymentManager;

final class OrderService
{
    public const PAID_STATES = ['paid', 'processing', 'shipped', 'completed'];

    public static function shippingOptions(int $subtotal): array
    {
        $free = (int) config('order.free_shipping_min', 0);
        $opts = [];
        foreach (config('shipping', []) as $key => $opt) {
            $cost = (int) $opt['cost'];
            $opts[$key] = [
                'name'          => $opt['name'],
                'original_cost' => $cost,
                'cost'          => ($free > 0 && $subtotal >= $free) ? 0 : $cost,
            ];
        }
        return $opts;
    }

    public static function availablePaymentMethods(): array
    {
        $m = ['qris', 'gateway'];
        if (config('payment.cod_enabled')) {
            $m[] = 'cod';
        }
        return $m;
    }

    /**
     * Buat pesanan dari item keranjang terpilih. Stok dikunci (SELECT ... FOR UPDATE)
     * sehingga tidak terjadi overselling saat dua pembeli checkout bersamaan.
     */
    public static function create(array $user, array $cartIds, array $data): array
    {
        $shippingKey = (string) ($data['shipping'] ?? '');
        $method = (string) ($data['payment_method'] ?? '');
        if (!in_array($method, self::availablePaymentMethods(), true)) {
            throw new \InvalidArgumentException('Metode pembayaran tidak valid.');
        }
        foreach (['recipient_name' => 'Nama penerima', 'phone' => 'Nomor HP', 'address' => 'Alamat'] as $f => $label) {
            if (trim((string) ($data[$f] ?? '')) === '') {
                throw new \InvalidArgumentException("$label wajib diisi.");
            }
        }
        if (!preg_match('/^[0-9+\-\s]{8,20}$/', (string) $data['phone'])) {
            throw new \InvalidArgumentException('Nomor HP tidak valid.');
        }

        $orderId = Database::transaction(function () use ($user, $cartIds, $data, $shippingKey, $method) {
            $ids = array_values(array_filter(array_map('intval', $cartIds)));
            if (!$ids) {
                throw new \InvalidArgumentException('Pilih minimal satu produk.');
            }
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $rows = Database::all(
                "SELECT c.id AS cart_id, c.qty, p.id, p.name, p.price, p.stock, p.is_active
                 FROM cart_items c JOIN products p ON p.id = c.product_id
                 WHERE c.user_id = ? AND c.id IN ($ph)
                 ORDER BY p.id
                 FOR UPDATE",
                array_merge([$user['id']], $ids)
            );
            if (!$rows) {
                throw new \InvalidArgumentException('Keranjang kosong.');
            }

            $subtotal = 0;
            foreach ($rows as $r) {
                if (!$r['is_active']) {
                    throw new \RuntimeException("Produk \"{$r['name']}\" sudah tidak dijual.");
                }
                if ((int) $r['qty'] > (int) $r['stock']) {
                    throw new \RuntimeException("Stok \"{$r['name']}\" tidak cukup (tersisa {$r['stock']}).");
                }
                $subtotal += (int) $r['price'] * (int) $r['qty'];
            }

            $options = self::shippingOptions($subtotal);
            if (!isset($options[$shippingKey])) {
                throw new \InvalidArgumentException('Pilih opsi pengiriman.');
            }
            $ship = $options[$shippingKey];
            $total = $subtotal + $ship['cost'];

            $isCod = $method === 'cod';
            $expires = $isCod ? null : date('Y-m-d H:i:s', time() + 60 * (int) config('order.expiry_minutes', 60));

            $orderId = Database::insert(
                'INSERT INTO orders (order_number, user_id, status, payment_method, subtotal, shipping_name, shipping_cost, total,
                                     recipient_name, phone, address, note, expires_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    self::generateNumber(), $user['id'], $isCod ? 'processing' : 'pending_payment', $method,
                    $subtotal, $ship['name'], $ship['cost'], $total,
                    mb_substr(trim($data['recipient_name']), 0, 100), mb_substr(trim($data['phone']), 0, 20),
                    trim($data['address']), mb_substr(trim((string) ($data['note'] ?? '')), 0, 255) ?: null, $expires,
                ]
            );

            foreach ($rows as $r) {
                Database::exec(
                    'INSERT INTO order_items (order_id, product_id, product_name, price, qty, subtotal) VALUES (?, ?, ?, ?, ?, ?)',
                    [$orderId, $r['id'], $r['name'], $r['price'], $r['qty'], (int) $r['price'] * (int) $r['qty']]
                );
                Database::exec('UPDATE products SET stock = stock - ? WHERE id = ?', [$r['qty'], $r['id']]);
                if ($isCod) {
                    Database::exec('UPDATE products SET sold = sold + ? WHERE id = ?', [$r['qty'], $r['id']]);
                }
            }
            Database::exec("DELETE FROM cart_items WHERE user_id = ? AND id IN ($ph)", array_merge([$user['id']], $ids));

            // Simpan alamat sebagai alamat default bila user belum punya.
            if (empty($user['address'])) {
                Database::exec('UPDATE users SET address = ?, phone = COALESCE(phone, ?) WHERE id = ?', [trim($data['address']), trim($data['phone']), $user['id']]);
            }
            return $orderId;
        });

        return self::find($orderId);
    }

    public static function generateNumber(): string
    {
        do {
            $n = 'EW' . date('ymd') . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
        } while (Database::value('SELECT 1 FROM orders WHERE order_number = ?', [$n]));
        return $n;
    }

    public static function find(int $id): ?array
    {
        return Database::one('SELECT o.*, u.name AS customer_name, u.email AS customer_email FROM orders o JOIN users u ON u.id = o.user_id WHERE o.id = ?', [$id]);
    }

    public static function findByNumber(string $number, ?int $userId = null): ?array
    {
        $sql = 'SELECT o.*, u.name AS customer_name, u.email AS customer_email FROM orders o JOIN users u ON u.id = o.user_id WHERE o.order_number = ?';
        $params = [$number];
        if ($userId !== null) {
            $sql .= ' AND o.user_id = ?';
            $params[] = $userId;
        }
        return Database::one($sql, $params);
    }

    public static function items(int $orderId): array
    {
        return Database::all(
            'SELECT oi.*, p.slug, p.image, p.emoji, p.name AS current_name
             FROM order_items oi LEFT JOIN products p ON p.id = oi.product_id
             WHERE oi.order_id = ? ORDER BY oi.id',
            [$orderId]
        );
    }

    /** Dipanggil ketika gateway mengonfirmasi pembayaran. Aman dipanggil berkali-kali (idempotent). */
    public static function markPaid(int $orderId): bool
    {
        return Database::transaction(function () use ($orderId) {
            $order = Database::one('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
            if (!$order || in_array($order['status'], self::PAID_STATES, true)) {
                return false;
            }
            $items = Database::all('SELECT product_id, qty FROM order_items WHERE order_id = ?', [$orderId]);
            $wasReleased = in_array($order['status'], ['expired', 'cancelled'], true);
            foreach ($items as $it) {
                if (!$it['product_id']) {
                    continue;
                }
                if ($wasReleased) {
                    // Pembayaran masuk setelah pesanan kedaluwarsa: stok diambil lagi.
                    Database::exec('UPDATE products SET stock = GREATEST(stock - ?, 0) WHERE id = ?', [$it['qty'], $it['product_id']]);
                }
                Database::exec('UPDATE products SET sold = sold + ? WHERE id = ?', [$it['qty'], $it['product_id']]);
            }
            Database::exec("UPDATE orders SET status = 'paid', payment_status = 'paid', paid_at = NOW() WHERE id = ?", [$orderId]);
            return true;
        });
    }

    /** Batalkan / kedaluwarsakan pesanan yang belum dibayar dan kembalikan stok. */
    public static function release(int $orderId, string $status = 'cancelled'): bool
    {
        if (!in_array($status, ['cancelled', 'expired'], true)) {
            throw new \InvalidArgumentException('Status tidak valid');
        }
        return Database::transaction(function () use ($orderId, $status) {
            $order = Database::one('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
            if (!$order || !in_array($order['status'], ['pending_payment', 'processing'], true)) {
                return false;
            }
            if ($order['status'] === 'processing' && $order['payment_method'] !== 'cod') {
                return false;
            }
            foreach (Database::all('SELECT product_id, qty FROM order_items WHERE order_id = ?', [$orderId]) as $it) {
                if ($it['product_id']) {
                    Database::exec('UPDATE products SET stock = stock + ? WHERE id = ?', [$it['qty'], $it['product_id']]);
                    if ($order['payment_method'] === 'cod') {
                        Database::exec('UPDATE products SET sold = GREATEST(sold - ?, 0) WHERE id = ?', [$it['qty'], $it['product_id']]);
                    }
                }
            }
            Database::exec('UPDATE orders SET status = ? WHERE id = ?', [$status, $orderId]);
            Database::exec("UPDATE payments SET status = 'expired' WHERE order_id = ? AND status = 'pending'", [$orderId]);
            return true;
        });
    }

    /**
     * Kedaluwarsakan pesanan yang lewat batas bayar. Sebelum itu status di gateway
     * dicek dulu supaya pembayaran yang sebenarnya sudah masuk tidak ikut dibatalkan.
     */
    public static function expireStale(int $limit = 20): int
    {
        $rows = Database::all(
            "SELECT id FROM orders WHERE status = 'pending_payment' AND expires_at IS NOT NULL AND expires_at < NOW() ORDER BY expires_at LIMIT " . (int) $limit
        );
        $count = 0;
        $pm = new PaymentManager();
        foreach ($rows as $r) {
            try {
                foreach (Database::all("SELECT * FROM payments WHERE order_id = ? AND status = 'pending'", [$r['id']]) as $p) {
                    $pm->sync($p, true);
                }
            } catch (\Throwable $e) {
                error_log('[ewarung] expireStale sync gagal: ' . $e->getMessage());
                continue; // coba lagi nanti, jangan batalkan saat gateway tidak bisa dihubungi
            }
            if (self::release((int) $r['id'], 'expired')) {
                $count++;
            }
        }
        return $count;
    }

    public static function setStatus(int $orderId, string $status, ?string $tracking = null): void
    {
        $allowed = ['paid', 'processing', 'shipped', 'completed', 'cancelled'];
        if (!in_array($status, $allowed, true)) {
            throw new \InvalidArgumentException('Status tidak valid.');
        }
        $order = self::find($orderId);
        if (!$order) {
            throw new \RuntimeException('Pesanan tidak ditemukan.');
        }
        if ($status === 'cancelled') {
            if (!self::release($orderId, 'cancelled')) {
                throw new \RuntimeException('Pesanan yang sudah dibayar tidak bisa dibatalkan dari sini (lakukan refund di dashboard gateway).');
            }
            return;
        }
        if ($order['status'] === 'pending_payment') {
            throw new \RuntimeException('Pesanan belum dibayar. Status akan berubah otomatis setelah pembayaran diterima.');
        }
        if (in_array($order['status'], ['cancelled', 'expired'], true)) {
            throw new \RuntimeException('Pesanan sudah dibatalkan/kedaluwarsa.');
        }
        $paymentStatus = $order['payment_status'];
        if ($order['payment_method'] === 'cod' && $status === 'completed') {
            $paymentStatus = 'paid';
        }
        Database::exec(
            'UPDATE orders SET status = ?, tracking_number = COALESCE(?, tracking_number), payment_status = ?,
                    paid_at = IF(? = "paid" AND paid_at IS NULL, NOW(), paid_at) WHERE id = ?',
            [$status, $tracking ?: null, $paymentStatus, $paymentStatus, $orderId]
        );
    }
}
