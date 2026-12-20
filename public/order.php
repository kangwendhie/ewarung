<?php
require __DIR__ . '/../app/bootstrap.php';

use App\Auth;
use App\Database;
use App\OrderService;
use App\Payment\PaymentManager;

$user = Auth::requireLogin();
$order = OrderService::findByNumber((string) ($_GET['no'] ?? ''), (int) $user['id']);
if (!$order) {
    http_response_code(404);
    exit('Pesanan tidak ditemukan.');
}

if (is_post()) {
    verify_csrf();
    $action = input('action');
    if ($action === 'cancel') {
        // Pastikan belum terbayar di gateway sebelum membatalkan.
        foreach (Database::all("SELECT * FROM payments WHERE order_id = ? AND status = 'pending'", [$order['id']]) as $p) {
            try {
                (new PaymentManager())->sync($p, true);
            } catch (Throwable $e) {
                error_log('[ewarung] cancel sync: ' . $e->getMessage());
            }
        }
        $fresh = OrderService::find((int) $order['id']);
        if ($fresh['status'] === 'pending_payment' && OrderService::release((int) $order['id'], 'cancelled')) {
            flash('success', 'Pesanan dibatalkan.');
        } else {
            flash('error', 'Pesanan tidak dapat dibatalkan.');
        }
    } elseif ($action === 'received' && $order['status'] === 'shipped') {
        OrderService::setStatus((int) $order['id'], 'completed');
        flash('success', 'Terima kasih! Pesanan selesai.');
    }
    redirect('order.php?no=' . urlencode($order['order_number']));
}

$items = OrderService::items((int) $order['id']);
$payment = PaymentManager::latest((int) $order['id']);
$steps = [
    ['Pesanan Dibuat', $order['created_at'], 'receipt'],
    [$order['payment_method'] === 'cod' ? 'Dikonfirmasi' : 'Pembayaran Diterima', $order['paid_at'] ?? ($order['payment_method'] === 'cod' ? $order['created_at'] : null), 'wallet'],
    ['Dikirim', null, 'truck'],
    ['Selesai', null, 'check'],
];
$level = match ($order['status']) {
    'pending_payment' => 1,
    'paid', 'processing' => 2,
    'shipped' => 3,
    'completed' => 4,
    default => 1,
};
$cancelled = in_array($order['status'], ['cancelled', 'expired'], true);

render('layout/header', ['title' => 'Rincian Pesanan', 'active' => 'orders', 'backUrl' => url('orders.php'), 'bodyClass' => 'has-back']);
?>
<div class="container" style="max-width:960px">
  <div class="flex-between">
    <h1 class="page-title">Rincian Pesanan</h1>
    <span class="small muted">No. <?= e($order['order_number']) ?> · <span class="badge <?= order_status_class($order['status']) ?>"><?= e(order_status_label($order['status'])) ?></span></span>
  </div>

  <?php if ($cancelled): ?>
    <div class="alert alert-warning">Pesanan <?= $order['status'] === 'expired' ? 'kedaluwarsa karena tidak dibayar sampai batas waktu' : 'telah dibatalkan' ?>.</div>
  <?php elseif ($order['status'] === 'pending_payment'): ?>
    <div class="alert alert-info flex-between"><span>Selesaikan pembayaran sebelum <b><?= e(format_date($order['expires_at'])) ?></b>.</span><a class="btn btn-primary btn-sm" href="<?= url('payment.php?no=' . urlencode($order['order_number'])) ?>">Bayar Sekarang</a></div>
  <?php endif; ?>

  <?php if (!$cancelled): ?>
  <div class="ck-card">
    <div class="timeline">
      <span class="tl-progress" style="width:<?= max(0, $level - 1) / 3 * 76 ?>%"></span>
      <?php foreach ($steps as $i => [$label, $time, $ic]): ?>
        <div class="tl-step <?= $i < $level ? 'done' : '' ?>"><span class="dot"><?= icon($ic, 20) ?></span><span><?= e($label) ?><?php if ($time && $i < $level): ?><br><span class="small muted"><?= e(format_date($time)) ?></span><?php endif; ?></span></div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <div class="ck-card addr">
    <h3><?= icon('pin', 18) ?> Alamat Pengiriman</h3>
    <b><?= e($order['recipient_name']) ?></b> <span class="muted">(<?= e($order['phone']) ?>)</span>
    <p class="mb-0" style="white-space:pre-line"><?= e($order['address']) ?></p>
    <p class="small muted mb-0"><?= icon('truck', 14) ?> <?= e($order['shipping_name']) ?><?= $order['tracking_number'] ? ' · No. Resi: <b>' . e($order['tracking_number']) . '</b>' : '' ?></p>
  </div>

  <div class="ck-card">
    <h3><?= icon('box', 18) ?> Produk</h3>
    <div class="ck-items">
      <?php foreach ($items as $it): $img = product_image($it); ?>
        <div class="ck-item">
          <div class="flex"><span class="thumb-sm thumb-xs" style="background:<?= e(product_tint(['slug' => $it['slug'] ?? $it['product_name']])) ?>"><?php if ($img): ?><img src="<?= e($img) ?>" alt=""><?php else: ?><?= e($it['emoji'] ?: '🛒') ?><?php endif; ?></span><span><?= e($it['product_name']) ?></span></div>
          <span class="hide-m muted"><?= rupiah($it['price']) ?></span>
          <span class="hide-m muted">x<?= (int) $it['qty'] ?></span>
          <span style="text-align:right"><?= rupiah($it['subtotal']) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
    <?php if ($order['note']): ?><p class="small muted">Catatan: <?= e($order['note']) ?></p><?php endif; ?>
    <div class="summary mt-2">
      <span>Subtotal Produk</span><span><?= rupiah($order['subtotal']) ?></span>
      <span>Ongkos Kirim</span><span><?= (int) $order['shipping_cost'] === 0 ? 'Gratis' : rupiah($order['shipping_cost']) ?></span>
      <span>Total Pesanan</span><span class="grand"><?= rupiah($order['total']) ?></span>
      <span>Metode Pembayaran</span><span><?= e(payment_method_label($order['payment_method'])) ?></span>
      <span>Status Pembayaran</span><span><?= $order['payment_status'] === 'paid' ? '<span class="badge badge-success">Lunas</span>' : ($order['payment_status'] === 'refunded' ? '<span class="badge badge-muted">Refund</span>' : '<span class="badge badge-warning">Belum Lunas</span>') ?></span>
      <?php if ($order['paid_at']): ?><span>Waktu Pembayaran</span><span><?= e(format_date($order['paid_at'])) ?></span><?php endif; ?>
      <?php if ($payment && $payment['transaction_id']): ?><span>ID Transaksi</span><span class="small"><?= e($payment['transaction_id']) ?></span><?php endif; ?>
    </div>
    <div class="ck-bottom">
      <a href="<?= url('orders.php') ?>" class="btn btn-ghost">Kembali</a>
      <span class="flex">
        <?php if ($order['status'] === 'pending_payment'): ?>
          <form method="post" data-confirm="Batalkan pesanan ini?"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-danger">Batalkan</button></form>
          <a class="btn btn-primary" href="<?= url('payment.php?no=' . urlencode($order['order_number'])) ?>">Bayar Sekarang</a>
        <?php elseif ($order['status'] === 'shipped'): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="received"><button class="btn btn-primary">Pesanan Diterima</button></form>
        <?php endif; ?>
      </span>
    </div>
  </div>
</div>
<?php render('layout/footer', ['active' => 'orders']);
