<?php
require __DIR__ . '/../../app/bootstrap.php';

use App\Auth;
use App\Database;
use App\OrderService;

Auth::requireAdmin();
OrderService::expireStale();

$paid = "status IN ('paid','processing','shipped','completed')";
$today = Database::one("SELECT COUNT(*) n, COALESCE(SUM(total),0) revenue FROM orders WHERE $paid AND DATE(COALESCE(paid_at, created_at)) = CURDATE()");
$month = Database::one("SELECT COUNT(*) n, COALESCE(SUM(total),0) revenue FROM orders WHERE $paid AND COALESCE(paid_at, created_at) >= DATE_FORMAT(CURDATE(), '%Y-%m-01')");
$toShip = (int) Database::value("SELECT COUNT(*) FROM orders WHERE status IN ('paid','processing')");
$unpaid = (int) Database::value("SELECT COUNT(*) FROM orders WHERE status = 'pending_payment'");
$lowStock = Database::all('SELECT id, name, stock, emoji, image, slug FROM products WHERE is_active = 1 AND stock <= 10 ORDER BY stock ASC LIMIT 8');
$recent = Database::all('SELECT o.*, u.name AS customer FROM orders o JOIN users u ON u.id = o.user_id ORDER BY o.created_at DESC LIMIT 8');

$daily = [];
for ($i = 6; $i >= 0; $i--) {
    $daily[date('Y-m-d', strtotime("-$i day"))] = 0;
}
foreach (Database::all("SELECT DATE(COALESCE(paid_at, created_at)) d, SUM(total) s FROM orders WHERE $paid AND COALESCE(paid_at, created_at) >= CURDATE() - INTERVAL 6 DAY GROUP BY d") as $r) {
    $daily[$r['d']] = (int) $r['s'];
}
$maxDaily = max(1, max($daily));
$days = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];

render('admin/header', ['title' => 'Dashboard', 'active' => 'dashboard']);
?>
<div class="stat-grid">
  <div class="stat"><div class="label"><?= icon('wallet', 16) ?> Penjualan Hari Ini</div><div class="value"><?= rupiah($today['revenue']) ?></div><div class="sub"><?= (int) $today['n'] ?> pesanan</div></div>
  <div class="stat"><div class="label"><?= icon('chart', 16) ?> Penjualan Bulan Ini</div><div class="value"><?= rupiah($month['revenue']) ?></div><div class="sub"><?= (int) $month['n'] ?> pesanan</div></div>
  <a class="stat" href="<?= url('admin/orders.php?status=packed') ?>"><div class="label"><?= icon('box', 16) ?> Perlu Dikirim</div><div class="value text-primary"><?= $toShip ?></div><div class="sub">sudah dibayar</div></a>
  <a class="stat" href="<?= url('admin/orders.php?status=pending_payment') ?>"><div class="label"><?= icon('clock', 16) ?> Menunggu Bayar</div><div class="value"><?= $unpaid ?></div><div class="sub">belum dibayar</div></a>
</div>

<div class="adm-grid-2">
  <div>
    <div class="panel">
      <div class="panel-head"><h2>Penjualan 7 Hari Terakhir</h2></div>
      <div class="panel-body">
        <div class="bars">
          <?php foreach ($daily as $d => $v): ?>
            <div class="bar" title="<?= e(format_date($d, false) . ': ' . rupiah($v)) ?>">
              <span><?= $v ? short_number((int) round($v / 1000)) . 'k' : '' ?></span>
              <i style="height:<?= max(2, round($v / $maxDaily * 120)) ?>px"></i>
              <span><?= $days[(int) date('w', strtotime($d))] ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <div class="panel">
      <div class="panel-head"><h2>Pesanan Terbaru</h2><a class="text-primary small" href="<?= url('admin/orders.php') ?>">Lihat semua</a></div>
      <div class="table-wrap">
        <table class="tbl">
          <tr><th>No. Pesanan</th><th>Pembeli</th><th>Metode</th><th class="num">Total</th><th>Status</th></tr>
          <?php foreach ($recent as $o): ?>
            <tr>
              <td><a class="text-primary" href="<?= url('admin/order.php?id=' . $o['id']) ?>"><?= e($o['order_number']) ?></a><div class="small muted"><?= e(format_date($o['created_at'])) ?></div></td>
              <td><?= e($o['customer']) ?></td>
              <td><?= e(strtoupper($o['payment_method'] === 'gateway' ? 'VA/E-Wallet' : $o['payment_method'])) ?></td>
              <td class="num"><?= rupiah($o['total']) ?></td>
              <td><span class="badge <?= order_status_class($o['status']) ?>"><?= e(order_status_label($o['status'])) ?></span></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$recent): ?><tr><td colspan="5" class="muted" style="text-align:center">Belum ada pesanan</td></tr><?php endif; ?>
        </table>
      </div>
    </div>
  </div>

  <div class="panel">
    <div class="panel-head"><h2>Stok Menipis</h2><a class="text-primary small" href="<?= url('admin/products.php?sort=stock') ?>">Kelola</a></div>
    <div class="table-wrap">
      <table class="tbl">
        <?php foreach ($lowStock as $p): ?>
          <tr>
            <td><a class="flex" href="<?= url('admin/product-form.php?id=' . $p['id']) ?>"><span class="thumb-sm thumb-xs" style="width:36px;height:36px;font-size:18px;background:<?= e(product_tint($p)) ?>"><?php if ($p['image']): ?><img src="<?= e(product_image($p)) ?>" alt=""><?php else: ?><?= e($p['emoji'] ?: '📦') ?><?php endif; ?></span><?= e($p['name']) ?></a></td>
            <td class="num"><span class="badge <?= (int) $p['stock'] <= 0 ? 'badge-danger' : 'badge-warning' ?>"><?= (int) $p['stock'] ?></span></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$lowStock): ?><tr><td class="muted" style="text-align:center">Semua stok aman 👍</td></tr><?php endif; ?>
      </table>
    </div>
  </div>
</div>
<?php render('admin/footer');
