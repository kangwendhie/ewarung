<?php
/**
 * WEBHOOK pembayaran.
 * Midtrans: Dashboard > Settings > Payment > Notification URL
 *           isi dengan  https://domain-anda/payment/notify.php
 */
require __DIR__ . '/../../app/bootstrap.php';

use App\Payment\PaymentManager;

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(['ok' => true, 'message' => 'eWarung payment notification endpoint']);
}

$body = (string) file_get_contents('php://input');
$headers = array_change_key_case(function_exists('getallheaders') ? getallheaders() : [], CASE_LOWER);

try {
    [$status, $res] = (new PaymentManager())->handleNotification($body, $headers);
    json_response($res, $status);
} catch (Throwable $e) {
    error_log('[ewarung] webhook error: ' . $e->getMessage());
    // 500 agar gateway mengirim ulang notifikasi nanti.
    json_response(['ok' => false, 'message' => 'server error'], 500);
}
