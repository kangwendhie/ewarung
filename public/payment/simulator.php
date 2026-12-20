<?php
/**
 * Simulator pembayaran (hanya aktif bila payment.driver = 'simulator').
 * Meniru aplikasi e-wallet / halaman bank: menekan "Bayar" mengirim notifikasi
 * bertanda tangan HMAC ke alur webhook yang sama dengan gateway sungguhan.
 */
require __DIR__ . '/../../app/bootstrap.php';

use App\Database;
use App\Payment\PaymentManager;
use App\Payment\SimulatorGateway;

if (config('payment.driver') !== 'simulator') {
    http_response_code(404);
    exit('Simulator tidak aktif.');
}

$ref = (string) ($_GET['ref'] ?? '');
$payment = Database::one('SELECT p.*, o.order_number, o.total FROM payments p JOIN orders o ON o.id = p.order_id WHERE p.reference = ?', [$ref]);
if (!$payment) {
    http_response_code(404);
    exit('Transaksi tidak ditemukan.');
}

$done = null;
if (is_post()) {
    verify_csrf();
    $result = input('result') === 'failed' ? 'failed' : 'paid';
    $body = json_encode([
        'reference'      => $payment['reference'],
        'status'         => $result,
        'amount'         => (int) $payment['amount'],
        'transaction_id' => $payment['transaction_id'] ?: 'SIM-' . strtoupper(bin2hex(random_bytes(6))),
        'paid_at'        => date('c'),
    ]);
    $pm = new PaymentManager(new SimulatorGateway());
    [$code] = $pm->handleNotification($body, ['x-simulator-signature' => SimulatorGateway::sign($body)]);
    $done = $code === 200 ? $result : 'error';
    $payment = Database::one('SELECT p.*, o.order_number, o.total FROM payments p JOIN orders o ON o.id = p.order_id WHERE p.reference = ?', [$ref]);
}
?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Simulator Pembayaran</title>
<link rel="stylesheet" href="<?= asset('css/style.css') ?>">
<style>
  body { background: linear-gradient(160deg, #1e3a8a, #0ea5e9); min-height: 100vh; display: grid; place-items: center; padding: 20px; }
  .phone { width: 100%; max-width: 380px; background: #fff; border-radius: 28px; overflow: hidden; box-shadow: 0 30px 60px rgba(0,0,0,.35); }
  .phone-head { background: #0b74e5; color: #fff; padding: 22px; text-align: center; }
  .phone-body { padding: 22px; }
  .amt { font-size: 34px; font-weight: 800; margin: 6px 0; }
</style>
</head>
<body>
<div class="phone">
  <div class="phone-head">
    <div class="small" style="opacity:.85">SIMULASI <?= $payment['method'] === 'qris' ? 'SCAN QRIS' : 'PAYMENT GATEWAY' ?></div>
    <div class="amt"><?= rupiah($payment['amount']) ?></div>
    <div class="small">ke <?= e(strtoupper((string) config('app.name'))) ?></div>
  </div>
  <div class="phone-body">
    <dl class="kv">
      <dt>No. Pesanan</dt><dd><?= e($payment['order_number']) ?></dd>
      <dt>Referensi</dt><dd><?= e($payment['reference']) ?></dd>
      <dt>Status</dt><dd><span class="badge <?= $payment['status'] === 'paid' ? 'badge-success' : ($payment['status'] === 'pending' ? 'badge-warning' : 'badge-muted') ?>"><?= e($payment['status']) ?></span></dd>
    </dl>
    <?php if ($done === 'paid'): ?>
      <div class="alert alert-success mt-2">Pembayaran berhasil dikirim. Kembali ke tab toko, halaman akan otomatis berubah.</div>
    <?php elseif ($done === 'failed'): ?>
      <div class="alert alert-warning mt-2">Pembayaran ditandai gagal.</div>
    <?php elseif ($done === 'error'): ?>
      <div class="alert alert-error mt-2">Notifikasi ditolak.</div>
    <?php endif; ?>

    <?php if ($payment['status'] === 'pending'): ?>
      <form method="post" class="mt-2">
        <?= csrf_field() ?>
        <button class="btn btn-primary btn-lg btn-block" name="result" value="paid" style="background:#0b74e5">Bayar <?= rupiah($payment['amount']) ?></button>
        <button class="btn btn-ghost btn-block mt-1" name="result" value="failed">Tolak / Gagalkan</button>
      </form>
    <?php endif; ?>
    <p class="small muted mt-2" style="text-align:center">Mode simulator untuk pengujian. Ubah <code>payment.driver</code> menjadi <code>midtrans</code> untuk pembayaran sungguhan.</p>
    <?php if ($payment['method'] === 'checkout'): ?>
      <a class="btn btn-ghost btn-block" href="<?= url('payment.php?no=' . urlencode($payment['order_number'])) ?>">Kembali ke Toko</a>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
