<?php
/**
 * Endpoint polling status pesanan untuk halaman pembayaran.
 * Jika masih pending, status dicek langsung ke gateway (fallback bila webhook belum masuk,
 * misalnya saat aplikasi berjalan di localhost yang tidak bisa dijangkau gateway).
 */
require __DIR__ . '/../../app/bootstrap.php';

use App\Auth;
use App\OrderService;
use App\Payment\PaymentManager;

$user = Auth::user();
if (!$user) {
    json_response(['error' => 'unauthenticated'], 401);
}
$order = OrderService::findByNumber((string) ($_GET['no'] ?? ''), (int) $user['id']);
if (!$order) {
    json_response(['error' => 'not_found'], 404);
}

$payment = PaymentManager::latest((int) $order['id']);
if ($order['status'] === 'pending_payment' && $payment && $payment['status'] === 'pending') {
    try {
        $payment = (new PaymentManager())->sync($payment);
    } catch (Throwable $e) {
        error_log('[ewarung] sync status gagal: ' . $e->getMessage());
    }
    if ($payment['status'] === 'pending' && $payment['expires_at'] && strtotime($payment['expires_at']) < time() - 30) {
        $payment['status'] = 'expired';
    }
    $order = OrderService::find((int) $order['id']);
}

json_response([
    'order_number'   => $order['order_number'],
    'order_status'   => $order['status'],
    'payment_status' => $order['payment_status'],
    'payment'        => $payment ? ['status' => $payment['status'], 'expires_at' => $payment['expires_at']] : null,
]);
