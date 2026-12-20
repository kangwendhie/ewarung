<?php
require __DIR__ . '/../../app/bootstrap.php';

use App\Auth;
use App\Database;
use App\OrderService;

Auth::requireAdmin();
OrderService::expireStale();

$filters = [
    ''                => ['Semua', null],
    'pending_payment' => ['Belum Bayar', ['pending_payment']],
    'packed'          => ['Perlu Dikirim', ['paid', 'processing']],
    'shipped'         => ['Dikirim', ['shipped']],
    'completed'       => ['Selesai', ['completed']],
    'cancelled'       => ['Batal/Kedaluwarsa', ['cancelled', 'expired']],
];
$status = isset($filters[$_GET['status'] ?? '']) ? (string) ($_GET['status'] ?? '') : '';
$q = trim((string) ($_GET['q'] ?? ''));

$where = ['1=1'];
$params = [];
if ($filters[$status][1]) {
    $where[] = 'o.status IN (' . implode(',', array_fill(0, count($filters[$status][1]), '?')) . ')';
    $params = array_merge($params, $filters[$status][1]);
}
if ($q !== '') {
    $where[] = '(o.order_number LIKE ? OR u.name LIKE ? OR o.recipient_name LIKE ? OR o.phone LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
$orders = Database::all(
    'SELECT o.*, u.name AS customer, (SELECT COUNT(*) FROM order_items i WHERE i.order_id = o.id) AS n_items
     FROM orders o JOIN users u ON u.id = o.user_id WHERE ' . implode(' AND ', $where) . ' ORDER BY o.created_at DESC LIMIT 200',
    $params
);

render('admin/header', ['title' => 'Pesanan', 'active' => 'orders']);
?>
<div class="panel" style="margin-top:0">
  <div class="panel-head">
    <div class="filters">
      <?php foreach ($filters as $k => [$label]): ?>
        <a class="pill <?= $status === $k ? 'active' : '' ?>" href="<?= url('admin/orders.php?' . http_build_query(['status' => $k, 'q' => $q])) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
    <form class="filters" method="get"><input type="hidden" name="status" value="<?= e($status) ?>"><input class="input" name="q" value="<?= e($q) ?>" placeholder="No. pesanan / nama / HP"><button class="btn btn-ghost btn-sm"><?= icon('search', 16) ?></button></form>
  </div>
  <div class="table-wrap">
    <table class="tbl">
      <tr><th>No. Pesanan</th><th>Pembeli</th><th>Item</th><th>Metode</th><th class="num">Total</th><th>Pembayaran</th><th>Status</th><th></th></tr>
      <?php foreach ($orders as $o): ?>
        <tr>
          <td><a class="text-primary" href="<?= url('admin/order.php?id=' . $o['id']) ?>"><b><?= e($o['order_number']) ?></b></a><div class="small muted"><?= e(format_date($o['created_at'])) ?></div></td>
          <td><?= e($o['recipient_name']) ?><div class="small muted"><?= e($o['phone']) ?></div></td>
          <td><?= (int) $o['n_items'] ?> produk</td>
          <td><?= e($o['payment_method'] === 'gateway' ? 'VA/E-Wallet' : strtoupper($o['payment_method'])) ?></td>
          <td class="num"><?= rupiah($o['total']) ?></td>
          <td><span class="badge <?= $o['payment_status'] === 'paid' ? 'badge-success' : 'badge-warning' ?>"><?= $o['payment_status'] === 'paid' ? 'Lunas' : ($o['payment_status'] === 'refunded' ? 'Refund' : 'Belum') ?></span></td>
          <td><span class="badge <?= order_status_class($o['status']) ?>"><?= e(order_status_label($o['status'])) ?></span></td>
          <td class="num"><a class="btn btn-ghost btn-sm" href="<?= url('admin/order.php?id=' . $o['id']) ?>">Detail</a></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$orders): ?><tr><td colspan="8" class="muted" style="text-align:center;padding:30px">Tidak ada pesanan</td></tr><?php endif; ?>
    </table>
  </div>
</div>
<?php render('admin/footer');
