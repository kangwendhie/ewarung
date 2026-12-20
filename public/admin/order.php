<?php
require __DIR__ . '/../../app/bootstrap.php';

use App\Auth;
use App\Database;
use App\OrderService;
use App\Payment\PaymentManager;

Auth::requireAdmin();
$id = (int) ($_GET['id'] ?? 0);
$order = OrderService::find($id);
if (!$order) {
    http_response_code(404);
    exit('Pesanan tidak ditemukan.');
}

if (is_post()) {
    verify_csrf();
    try {
        if (input('action') === 'sync') {
            $pm = new PaymentManager();
            foreach (Database::all("SELECT * FROM payments WHERE order_id = ? AND status = 'pending'", [$id]) as $p) {
                $pm->sync($p, true);
            }
            flash('success', 'Status pembayaran disinkronkan dengan gateway.');
        } else {
            OrderService::setStatus($id, (string) input('status'), trim((string) input('tracking_number')) ?: null);
            flash('success', 'Status pesanan diperbarui.');
        }
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
    }
    redirect('admin/order.php?id=' . $id);
}

$items = OrderService::items($id);
$payments = Database::all('SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC', [$id]);
$next = match ($order['status']) {
    'paid'       => ['processing' => 'Proses / Kemas', 'shipped' => 'Kirim Pesanan'],
    'processing' => ['shipped' => 'Kirim Pesanan'] + ($order['payment_method'] === 'cod' ? ['cancelled' => 'Batalkan'] : []),
    'shipped'    => ['completed' => 'Tandai Selesai'],
    'pending_payment' => ['cancelled' => 'Batalkan'],
    default      => [],
};

render('admin/header', ['title' => 'Pesanan ' . $order['order_number'], 'active' => 'orders']);
?>
<a href="<?= url('admin/orders.php') ?>" class="small text-primary"><?= icon('back', 14) ?> Kembali ke daftar</a>
<div class="adm-grid-2 mt-1">
  <div>
    <div class="panel" style="margin-top:0">
      <div class="panel-head"><h2>Produk Dipesan</h2><span class="badge <?= order_status_class($order['status']) ?>"><?= e(order_status_label($order['status'])) ?></span></div>
      <div class="table-wrap">
        <table class="tbl">
          <tr><th>Produk</th><th class="num">Harga</th><th class="num">Qty</th><th class="num">Subtotal</th></tr>
          <?php foreach ($items as $it): ?>
            <tr><td><?= e($it['product_name']) ?></td><td class="num"><?= rupiah($it['price']) ?></td><td class="num"><?= (int) $it['qty'] ?></td><td class="num"><?= rupiah($it['subtotal']) ?></td></tr>
          <?php endforeach; ?>
          <tr><td colspan="3" class="num muted">Ongkir (<?= e($order['shipping_name']) ?>)</td><td class="num"><?= rupiah($order['shipping_cost']) ?></td></tr>
          <tr><td colspan="3" class="num"><b>Total</b></td><td class="num"><b class="text-primary" style="font-size:18px"><?= rupiah($order['total']) ?></b></td></tr>
        </table>
      </div>
    </div>

    <div class="panel">
      <div class="panel-head"><h2>Riwayat Pembayaran</h2>
        <?php if ($order['status'] === 'pending_payment' && $payments): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="sync"><button class="btn btn-ghost btn-sm">Cek Status ke Gateway</button></form>
        <?php endif; ?>
      </div>
      <div class="table-wrap">
        <table class="tbl">
          <tr><th>Referensi</th><th>Gateway</th><th>Metode</th><th>ID Transaksi</th><th>Status</th><th>Waktu</th></tr>
          <?php foreach ($payments as $p): ?>
            <tr>
              <td><?= e($p['reference']) ?></td><td><?= e($p['gateway']) ?></td><td><?= e(strtoupper($p['method'])) ?></td>
              <td class="small"><?= e((string) $p['transaction_id']) ?></td>
              <td><span class="badge <?= $p['status'] === 'paid' ? 'badge-success' : ($p['status'] === 'pending' ? 'badge-warning' : 'badge-muted') ?>"><?= e($p['status']) ?></span></td>
              <td class="small"><?= e(format_date($p['paid_at'] ?? $p['created_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$payments): ?><tr><td colspan="6" class="muted" style="text-align:center"><?= $order['payment_method'] === 'cod' ? 'Pesanan COD — dibayar tunai ke kurir.' : 'Belum ada transaksi.' ?></td></tr><?php endif; ?>
        </table>
      </div>
    </div>
  </div>

  <div>
    <div class="panel" style="margin-top:0">
      <div class="panel-head"><h2>Pengiriman</h2></div>
      <div class="panel-body">
        <b><?= e($order['recipient_name']) ?></b> · <?= e($order['phone']) ?>
        <p style="white-space:pre-line" class="mt-1"><?= e($order['address']) ?></p>
        <?php if ($order['note']): ?><div class="alert alert-warning">Catatan: <?= e($order['note']) ?></div><?php endif; ?>
        <dl class="kv">
          <dt>Akun</dt><dd><?= e($order['customer_name']) ?></dd>
          <dt>Kurir</dt><dd><?= e($order['shipping_name']) ?></dd>
          <dt>Resi</dt><dd><?= e($order['tracking_number'] ?: '-') ?></dd>
          <dt>Metode bayar</dt><dd><?= e(payment_method_label($order['payment_method'])) ?></dd>
          <dt>Dibuat</dt><dd><?= e(format_date($order['created_at'])) ?></dd>
          <dt>Dibayar</dt><dd><?= e(format_date($order['paid_at'])) ?></dd>
        </dl>
      </div>
    </div>

    <?php if ($next): ?>
    <div class="panel">
      <div class="panel-head"><h2>Perbarui Status</h2></div>
      <div class="panel-body">
        <form method="post">
          <?= csrf_field() ?>
          <?php if (isset($next['shipped'])): ?>
            <div class="form-group"><label>Nomor Resi (opsional)</label><input class="input" name="tracking_number" value="<?= e((string) $order['tracking_number']) ?>"></div>
          <?php endif; ?>
          <div class="flex" style="flex-wrap:wrap">
            <?php foreach ($next as $st => $label): ?>
              <button class="btn <?= $st === 'cancelled' ? 'btn-danger' : 'btn-primary' ?>" name="status" value="<?= e($st) ?>" <?= $st === 'cancelled' ? 'onclick="return confirm(\'Batalkan pesanan? Stok akan dikembalikan.\')"' : '' ?>><?= e($label) ?></button>
            <?php endforeach; ?>
          </div>
          <?php if ($order['status'] === 'pending_payment'): ?><p class="help mt-1">Status akan berubah otomatis menjadi "Dikemas" setelah pembayaran diterima gateway.</p><?php endif; ?>
        </form>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php render('admin/footer');
