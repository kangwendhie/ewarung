<?php
/** Halaman tujuan setelah pembeli selesai di Snap (Finish Redirect URL). */
require __DIR__ . '/../../app/bootstrap.php';

use App\Auth;
use App\OrderService;
use App\Payment\PaymentManager;

$user = Auth::requireLogin();
$no = (string) ($_GET['order'] ?? '');
// Midtrans menambahkan ?order_id=REFERENSI; ambil nomor pesanan dari situ bila perlu.
if ($no === '' && isset($_GET['order_id'])) {
    $no = preg_replace('/-\d+$/', '', (string) $_GET['order_id']);
}
$order = OrderService::findByNumber($no, (int) $user['id']);
if (!$order) {
    redirect('orders.php');
}
if ($order['status'] === 'pending_payment' && ($p = PaymentManager::latest((int) $order['id']))) {
    try {
        (new PaymentManager())->sync($p, true);
    } catch (Throwable $e) {
        error_log('[ewarung] finish sync: ' . $e->getMessage());
    }
}
redirect('payment.php?no=' . urlencode($order['order_number']));
